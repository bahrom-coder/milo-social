package uz.socialmvp.app.ui.rtc

import android.Manifest
import android.content.pm.PackageManager
import android.media.AudioManager
import android.media.ToneGenerator
import android.os.Bundle
import android.view.View
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import com.google.gson.Gson
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import org.webrtc.IceCandidate
import org.webrtc.MediaConstraints
import org.webrtc.PeerConnection
import org.webrtc.SessionDescription
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.CallStartRequest
import uz.socialmvp.app.data.model.CallStatusRequest
import uz.socialmvp.app.data.model.IceServerDto
import uz.socialmvp.app.data.model.RtcSignalDto
import uz.socialmvp.app.data.model.RtcSignalRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityCallBinding
import uz.socialmvp.app.rtc.SimpleSdpObserver
import uz.socialmvp.app.rtc.WebRtcClientHelper

class CallActivity : AppCompatActivity() {

    private lateinit var binding: ActivityCallBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var rtcHelper: WebRtcClientHelper
    private val gson = Gson()

    private var peerConnection: PeerConnection? = null
    private var role: String = "caller"
    private var callType: String = "video"
    private var targetUserId: Int = 0
    private var callId: Int = 0
    private var peerId: Int = 0
    private var lastSignalId: Long = 0L
    private var offerHandled = false
    private var answerHandled = false
    private var ended = false
    private var micMuted = false
    private var camOff = false
    private var speakerOn = true
    private var ringbackJob: Job? = null
    private var toneGenerator: ToneGenerator? = null
    private val pendingIce = mutableListOf<IceCandidate>()

    private val permissionLauncher =
        registerForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { grants ->
            if (grants.values.all { it }) {
                startRtcSession()
            } else {
                Toast.makeText(this, "Kamera va mikrofon ruxsati kerak", Toast.LENGTH_SHORT).show()
                finish()
            }
        }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        volumeControlStream = AudioManager.STREAM_VOICE_CALL
        binding = ActivityCallBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        role = intent.getStringExtra(EXTRA_ROLE) ?: "caller"
        callType = intent.getStringExtra(EXTRA_CALL_TYPE) ?: "video"
        targetUserId = intent.getIntExtra(EXTRA_USER_ID, 0)
        callId = intent.getIntExtra(EXTRA_CALL_ID, 0)
        peerId = intent.getIntExtra(EXTRA_PEER_ID, targetUserId)
        val peerName = intent.getStringExtra(EXTRA_PEER_NAME) ?: "Foydalanuvchi"

        binding.tvCallPeer.text = "@$peerName"
        binding.tvCallStatus.text = if (role == "caller") "Chaqirilmoqda..." else "Ulanmoqda..."
        if (callType == "audio") {
            binding.localVideoView.visibility = View.GONE
            binding.remoteVideoView.visibility = View.GONE
            binding.btnToggleCam.visibility = View.GONE
        }

        rtcHelper = WebRtcClientHelper(this)
        if (callType == "video") {
            binding.remoteVideoView.init(rtcHelper.eglBase.eglBaseContext, null)
            binding.localVideoView.init(rtcHelper.eglBase.eglBaseContext, null)
            binding.localVideoView.setMirror(true)
            binding.localVideoView.setZOrderMediaOverlay(true)
        }

        setupButtons()
        ensurePermissionsAndStart()
    }

    private fun setupButtons() {
        binding.btnMuteMic.setOnClickListener {
            micMuted = !micMuted
            rtcHelper.setMicrophoneMuted(micMuted)
            binding.btnMuteMic.text = if (micMuted) "O'chiq" else "Ovoz"
        }

        binding.btnSpeaker.setOnClickListener {
            speakerOn = !speakerOn
            rtcHelper.setSpeakerphone(speakerOn)
            binding.btnSpeaker.text = if (speakerOn) "Karnay" else "Quloqchin"
        }

        binding.btnToggleCam.setOnClickListener {
            camOff = !camOff
            rtcHelper.localVideoTrack?.setEnabled(!camOff)
            binding.btnToggleCam.text = if (camOff) "Yopiq" else "Kamera"
        }

        binding.btnHangup.setOnClickListener {
            endCall("ended")
        }
    }

    private fun ensurePermissionsAndStart() {
        val needed = mutableListOf(Manifest.permission.RECORD_AUDIO)
        if (callType == "video") needed.add(Manifest.permission.CAMERA)

        val missing = needed.filter {
            ContextCompat.checkSelfPermission(this, it) != PackageManager.PERMISSION_GRANTED
        }
        if (missing.isEmpty()) {
            startRtcSession()
        } else {
            permissionLauncher.launch(missing.toTypedArray())
        }
    }

    private fun startRtcSession() {
        rtcHelper.startAudioRouting(speakerOn)
        rtcHelper.startLocalMedia(
            enableVideo = callType == "video",
            localRenderer = if (callType == "video") binding.localVideoView else null
        )

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                if (role == "caller") {
                    startRingbackTone()
                    val res = api.startCall(request = CallStartRequest(targetUserId, callType))
                    callId = res.call.id
                    peerId = res.call.calleeId
                    setupPeerConnection(res.iceServers)
                    createAndSendOffer()
                } else {
                    api.updateCallStatus(request = CallStatusRequest(callId, "accepted"))
                    val poll = api.pollCall(callId = callId, afterId = 0)
                    peerId = poll.call.callerId
                    setupPeerConnection(poll.iceServers)
                    processSignals(poll.signals)
                }
                startPollingLoop()
            } catch (e: Exception) {
                Toast.makeText(this@CallActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                finish()
            }
        }
    }

    private fun setupPeerConnection(iceServers: List<IceServerDto>) {
        peerConnection = rtcHelper.createPeerConnection(
            iceServersDto = iceServers,
            onIceCandidate = { candidate ->
                if (callId > 0 && peerId > 0) {
                    val json = gson.toJson(
                        mapOf(
                            "sdpMid" to candidate.sdpMid,
                            "sdpMLineIndex" to candidate.sdpMLineIndex,
                            "candidate" to candidate.sdp
                        )
                    )
                    lifecycleScope.launch {
                        runCatching {
                            RetrofitClient.getApiService(tokenManager).sendRtcSignal(
                                request = RtcSignalRequest("call", callId, peerId, "ice", json)
                            )
                        }
                    }
                }
            },
            onRemoteVideoTrack = { track ->
                runOnUiThread {
                    stopRingbackTone()
                    if (callType == "video") {
                        track.addSink(binding.remoteVideoView)
                    }
                    binding.tvCallStatus.text = "Jonli aloqa"
                }
            },
            onConnectionChange = { state ->
                runOnUiThread {
                    when (state) {
                        PeerConnection.IceConnectionState.CONNECTED,
                        PeerConnection.IceConnectionState.COMPLETED -> {
                            stopRingbackTone()
                            binding.tvCallStatus.text = "Jonli aloqa"
                        }
                        PeerConnection.IceConnectionState.DISCONNECTED -> {
                            binding.tvCallStatus.text = "Qayta ulanilmoqda..."
                        }
                        PeerConnection.IceConnectionState.FAILED -> {
                            stopRingbackTone()
                            endCall("ended")
                        }
                        else -> {}
                    }
                }
            },
            onRemoteAudioTrack = {
                runOnUiThread {
                    stopRingbackTone()
                    binding.tvCallStatus.text = "Jonli aloqa"
                }
            }
        )
    }

    private fun buildSdpConstraints(): MediaConstraints = MediaConstraints().apply {
        mandatory.add(MediaConstraints.KeyValuePair("OfferToReceiveAudio", "true"))
        mandatory.add(
            MediaConstraints.KeyValuePair(
                "OfferToReceiveVideo",
                if (callType == "video") "true" else "false"
            )
        )
    }

    private fun createAndSendOffer() {
        val pc = peerConnection ?: return
        pc.createOffer(SimpleSdpObserver(onCreateSuccessCallback = { sdp ->
            pc.setLocalDescription(SimpleSdpObserver(), sdp)
            val json = gson.toJson(mapOf("type" to "offer", "sdp" to sdp.description))
            lifecycleScope.launch {
                runCatching {
                    RetrofitClient.getApiService(tokenManager).sendRtcSignal(
                        request = RtcSignalRequest("call", callId, peerId, "offer", json)
                    )
                }
            }
        }), buildSdpConstraints())
    }

    private fun startPollingLoop() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            while (isActive && !ended && callId > 0) {
                delay(1000)
                runCatching {
                    val res = api.pollCall(callId = callId, afterId = lastSignalId)
                    if (res.call.status == "accepted") {
                        stopRingbackTone()
                    }
                    if (res.call.status in listOf("rejected", "ended", "missed")) {
                        endCall(res.call.status, notifyServer = false)
                        return@launch
                    }
                    processSignals(res.signals)
                }
            }
        }
    }

    private fun processSignals(signals: List<RtcSignalDto>) {
        val pc = peerConnection ?: return
        for (sig in signals) {
            lastSignalId = maxOf(lastSignalId, sig.id)
            val map = runCatching { gson.fromJson(sig.payload, Map::class.java) }.getOrNull() ?: continue

            when (sig.signalType) {
                "offer" -> if (!offerHandled) {
                    offerHandled = true
                    val sdpStr = map["sdp"] as? String ?: continue
                    val remote = SessionDescription(SessionDescription.Type.OFFER, sdpStr)
                    pc.setRemoteDescription(SimpleSdpObserver(onSetSuccessCallback = {
                        synchronized(pendingIce) {
                            pendingIce.forEach { pc.addIceCandidate(it) }
                            pendingIce.clear()
                        }
                        pc.createAnswer(SimpleSdpObserver(onCreateSuccessCallback = { ans ->
                            pc.setLocalDescription(SimpleSdpObserver(), ans)
                            val json = gson.toJson(mapOf("type" to "answer", "sdp" to ans.description))
                            lifecycleScope.launch {
                                runCatching {
                                    RetrofitClient.getApiService(tokenManager).sendRtcSignal(
                                        request = RtcSignalRequest("call", callId, peerId, "answer", json)
                                    )
                                }
                            }
                        }), buildSdpConstraints())
                    }), remote)
                }

                "answer" -> if (!answerHandled) {
                    answerHandled = true
                    stopRingbackTone()
                    val sdpStr = map["sdp"] as? String ?: continue
                    val remote = SessionDescription(SessionDescription.Type.ANSWER, sdpStr)
                    pc.setRemoteDescription(SimpleSdpObserver(onSetSuccessCallback = {
                        synchronized(pendingIce) {
                            pendingIce.forEach { pc.addIceCandidate(it) }
                            pendingIce.clear()
                        }
                    }), remote)
                }

                "ice" -> {
                    val mid = map["sdpMid"] as? String ?: continue
                    val idx = (map["sdpMLineIndex"] as? Number)?.toInt() ?: 0
                    val cand = map["candidate"] as? String ?: continue
                    val ice = IceCandidate(mid, idx, cand)
                    if (pc.remoteDescription != null) {
                        pc.addIceCandidate(ice)
                    } else {
                        synchronized(pendingIce) {
                            pendingIce.add(ice)
                        }
                    }
                }

                "hangup" -> {
                    endCall("ended", notifyServer = false)
                    return
                }
            }
        }
    }

    private fun startRingbackTone() {
        if (ringbackJob != null || ended) return
        ringbackJob = lifecycleScope.launch {
            runCatching {
                toneGenerator = ToneGenerator(AudioManager.STREAM_VOICE_CALL, 65)
                while (isActive && !ended && !answerHandled) {
                    toneGenerator?.startTone(ToneGenerator.TONE_SUP_RINGTONE, 950)
                    delay(3200)
                }
            }
        }
    }

    private fun stopRingbackTone() {
        ringbackJob?.cancel()
        ringbackJob = null
        runCatching {
            toneGenerator?.stopTone()
            toneGenerator?.release()
        }
        toneGenerator = null
    }

    private fun endCall(status: String, notifyServer: Boolean = true) {
        if (ended) return
        ended = true
        stopRingbackTone()
        if (notifyServer && callId > 0) {
            lifecycleScope.launch {
                runCatching {
                    RetrofitClient.getApiService(tokenManager)
                        .updateCallStatus(request = CallStatusRequest(callId, status))
                }
            }
        }
        finish()
    }

    override fun onDestroy() {
        stopRingbackTone()
        super.onDestroy()
        peerConnection?.close()
        peerConnection?.dispose()
        peerConnection = null
        if (callType == "video") {
            binding.localVideoView.release()
            binding.remoteVideoView.release()
        }
        rtcHelper.release()
    }

    companion object {
        const val EXTRA_ROLE = "extra_role"
        const val EXTRA_CALL_TYPE = "extra_call_type"
        const val EXTRA_USER_ID = "extra_user_id"
        const val EXTRA_CALL_ID = "extra_call_id"
        const val EXTRA_PEER_ID = "extra_peer_id"
        const val EXTRA_PEER_NAME = "extra_peer_name"
    }
}
