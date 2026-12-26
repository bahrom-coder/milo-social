package uz.socialmvp.app.ui.spaces

import android.Manifest
import android.content.pm.PackageManager
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.google.gson.Gson
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import org.webrtc.IceCandidate
import org.webrtc.PeerConnection
import org.webrtc.SessionDescription
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.AudioSpaceDto
import uz.socialmvp.app.data.model.IceServerDto
import uz.socialmvp.app.data.model.RtcSignalRequest
import uz.socialmvp.app.data.model.SpaceCreateRequest
import uz.socialmvp.app.data.model.SpaceIdRequest
import uz.socialmvp.app.data.model.SpaceParticipantDto
import uz.socialmvp.app.data.model.SpacePromoteRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivitySpacesBinding
import uz.socialmvp.app.databinding.ItemListCardBinding
import uz.socialmvp.app.databinding.ItemMessageBinding
import uz.socialmvp.app.rtc.SimpleSdpObserver
import uz.socialmvp.app.rtc.WebRtcClientHelper

class SpacesActivity : AppCompatActivity() {

    private lateinit var binding: ActivitySpacesBinding
    private lateinit var tokenManager: TokenManager
    private val gson = Gson()

    private var activeSpaceId = 0
    private var isHost = false
    private var lastSignalId = 0L
    private var iceServers = emptyList<IceServerDto>()
    private var rtcHelper: WebRtcClientHelper? = null
    private val peers = mutableMapOf<Int, PeerConnection>()

    private lateinit var spaceAdapter: SpaceAdapter
    private lateinit var partAdapter: ParticipantAdapter

    private val micPerm = registerForActivityResult(ActivityResultContracts.RequestPermission()) { _ -> }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivitySpacesBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        spaceAdapter = SpaceAdapter { sp -> enterSpace(sp.id, false) }
        partAdapter = ParticipantAdapter { p ->
            if (isHost && p.role != "host") {
                val api = RetrofitClient.getApiService(tokenManager)
                val nextRole = if (p.role == "speaker") "listener" else "speaker"
                lifecycleScope.launch {
                    runCatching {
                        api.promoteSpace(request = SpacePromoteRequest(activeSpaceId, p.userId, nextRole))
                    }
                }
            }
        }

        binding.recyclerSpaces.layoutManager = LinearLayoutManager(this)
        binding.btnBack.setOnClickListener {
            if (activeSpaceId > 0) exitCurrentSpace() else finish()
        }
        binding.btnCreateSpace.setOnClickListener { showCreateDialog() }
        binding.btnRaiseHand.setOnClickListener {
            val api = RetrofitClient.getApiService(tokenManager)
            lifecycleScope.launch {
                runCatching {
                    val res = api.raiseHand(request = SpaceIdRequest(activeSpaceId))
                    binding.btnRaiseHand.text = if (res.handRaised) "✋ Qo'l ko'tarildi" else "✋ Qo'l ko'tarish"
                }
            }
        }
        binding.btnLeaveOrEndSpace.setOnClickListener { exitCurrentSpace() }

        showLobby()
        startPolling()
    }

    private fun showLobby() {
        binding.tvSpaceHeader.text = "🎙 Audio Xonalar"
        binding.btnCreateSpace.visibility = View.VISIBLE
        binding.spaceControlsBar.visibility = View.GONE
        binding.recyclerSpaces.adapter = spaceAdapter
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching { spaceAdapter.submit(api.getSpaces().spaces) }
        }
    }

    private fun showCreateDialog() {
        val et = EditText(this).apply { hint = "Audio xona mavzusi..." }
        AlertDialog.Builder(this)
            .setTitle("Yangi Audio Xona")
            .setView(et)
            .setPositiveButton("Ochish") { _, _ ->
                val title = et.text.toString().trim().ifEmpty { "Ovozli xona" }
                if (ContextCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
                    micPerm.launch(Manifest.permission.RECORD_AUDIO)
                }
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.createSpace(request = SpaceCreateRequest(title))
                        iceServers = res.iceServers
                        enterSpace(res.spaceId, true)
                    }.onFailure {
                        Toast.makeText(this@SpacesActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun enterSpace(spaceId: Int, createdByMe: Boolean) {
        activeSpaceId = spaceId
        isHost = createdByMe
        lastSignalId = 0L
        binding.btnCreateSpace.visibility = View.GONE
        binding.spaceControlsBar.visibility = View.VISIBLE
        binding.btnRaiseHand.visibility = if (createdByMe) View.GONE else View.VISIBLE
        binding.btnLeaveOrEndSpace.text = if (createdByMe) "Yakunlash" else "Chiqish"
        binding.recyclerSpaces.adapter = partAdapter

        if (rtcHelper == null) {
            rtcHelper = WebRtcClientHelper(this).also {
                it.startAudioRouting(true)
                if (createdByMe) it.startLocalMedia(false, null)
            }
        }

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            if (!createdByMe) {
                runCatching { api.joinSpace(request = SpaceIdRequest(spaceId)) }
            }
        }
    }

    private fun exitCurrentSpace() {
        val sid = activeSpaceId
        val wasHost = isHost
        activeSpaceId = 0
        peers.values.forEach { it.close() }
        peers.clear()
        rtcHelper?.release()
        rtcHelper = null
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            if (sid > 0) {
                runCatching {
                    if (wasHost) api.endSpace(request = SpaceIdRequest(sid))
                    else api.leaveSpace(request = SpaceIdRequest(sid))
                }
            }
            showLobby()
        }
    }

    private fun startPolling() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                while (isActive) {
                    delay(2000)
                    if (activeSpaceId > 0) {
                        runCatching {
                            val res = api.pollSpace(activeSpaceId, lastSignalId)
                            if (res.space.status != "live") {
                                Toast.makeText(this@SpacesActivity, "Audio xona yakunlandi", Toast.LENGTH_SHORT).show()
                                exitCurrentSpace()
                            } else {
                                isHost = res.space.isHost
                                iceServers = res.iceServers
                                binding.tvSpaceHeader.text = "🎙 ${res.space.title}"
                                partAdapter.submit(res.participants)
                                res.signals.forEach { sig ->
                                    lastSignalId = maxOf(lastSignalId, sig.id)
                                    handleSignal(sig.senderId, sig.signalType, sig.payload)
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    private fun handleSignal(peerId: Int, type: String, payload: String) {
        val helper = rtcHelper ?: return
        val api = RetrofitClient.getApiService(tokenManager)
        if (type == "join" && isHost) {
            val pc = helper.createPeerConnection(
                iceServers,
                onIceCandidate = { cand ->
                    lifecycleScope.launch {
                        runCatching {
                            api.sendRtcSignal(request = RtcSignalRequest("space", activeSpaceId, peerId, "ice", gson.toJson(cand)))
                        }
                    }
                }
            ) ?: return
            peers[peerId] = pc
            pc.createOffer(SimpleSdpObserver(onCreateSuccessCallback = { desc ->
                pc.setLocalDescription(SimpleSdpObserver(), desc)
                lifecycleScope.launch {
                    runCatching {
                        api.sendRtcSignal(request = RtcSignalRequest("space", activeSpaceId, peerId, "offer", gson.toJson(desc)))
                    }
                }
            }), org.webrtc.MediaConstraints())
        } else if (type == "offer") {
            val pc = helper.createPeerConnection(
                iceServers,
                onIceCandidate = { cand ->
                    lifecycleScope.launch {
                        runCatching {
                            api.sendRtcSignal(request = RtcSignalRequest("space", activeSpaceId, peerId, "ice", gson.toJson(cand)))
                        }
                    }
                }
            ) ?: return
            peers[peerId] = pc
            val sdp = gson.fromJson(payload, SessionDescription::class.java)
            pc.setRemoteDescription(SimpleSdpObserver(), sdp)
            pc.createAnswer(SimpleSdpObserver(onCreateSuccessCallback = { desc ->
                pc.setLocalDescription(SimpleSdpObserver(), desc)
                lifecycleScope.launch {
                    runCatching {
                        api.sendRtcSignal(request = RtcSignalRequest("space", activeSpaceId, peerId, "answer", gson.toJson(desc)))
                    }
                }
            }), org.webrtc.MediaConstraints())
        } else if (type == "answer") {
            val sdp = gson.fromJson(payload, SessionDescription::class.java)
            peers[peerId]?.setRemoteDescription(SimpleSdpObserver(), sdp)
        } else if (type == "ice") {
            val cand = gson.fromJson(payload, IceCandidate::class.java)
            peers[peerId]?.addIceCandidate(cand)
        }
    }

    override fun onDestroy() {
        rtcHelper?.release()
        super.onDestroy()
    }

    private class SpaceAdapter(
        private val onClick: (AudioSpaceDto) -> Unit
    ) : RecyclerView.Adapter<SpaceAdapter.Holder>() {
        private var items = emptyList<AudioSpaceDto>()
        fun submit(list: List<AudioSpaceDto>) { items = list; notifyDataSetChanged() }
        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int) =
            Holder(ItemListCardBinding.inflate(LayoutInflater.from(parent.context), parent, false))
        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount() = items.size
        inner class Holder(private val b: ItemListCardBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(s: AudioSpaceDto) {
                b.tvCardBadge.text = "🎙"
                b.tvCardTitle.text = s.title
                b.tvCardSubtitle.text = "@${s.hostUsername} • ${s.participantsCount} ishtirokchi"
                b.tvCardMeta.visibility = View.VISIBLE
                b.tvCardMeta.text = "Spikerlar: ${s.speakersCount}"
                b.root.setOnClickListener { onClick(s) }
            }
        }
    }

    private class ParticipantAdapter(
        private val onClick: (SpaceParticipantDto) -> Unit
    ) : RecyclerView.Adapter<ParticipantAdapter.Holder>() {
        private var items = emptyList<SpaceParticipantDto>()
        fun submit(list: List<SpaceParticipantDto>) { items = list; notifyDataSetChanged() }
        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int) =
            Holder(ItemListCardBinding.inflate(LayoutInflater.from(parent.context), parent, false))
        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount() = items.size
        inner class Holder(private val b: ItemListCardBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(p: SpaceParticipantDto) {
                b.tvCardBadge.text = when (p.role) {
                    "host" -> "👑"
                    "speaker" -> "🎙"
                    else -> "🎧"
                }
                b.tvCardTitle.text = "@${p.username}${if (p.handRaised) " ✋" else ""}"
                b.tvCardSubtitle.text = when (p.role) {
                    "host" -> "Host"
                    "speaker" -> "Spiker"
                    else -> "Tinglovchi"
                }
                if (p.handRaised) {
                    b.tvCardMeta.visibility = View.VISIBLE
                    b.tvCardMeta.text = "So'z so'ramoqda"
                } else {
                    b.tvCardMeta.visibility = View.GONE
                }
                b.root.setOnClickListener { onClick(p) }
            }
        }
    }
}
