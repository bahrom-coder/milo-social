package uz.socialmvp.app.rtc

import android.content.Context
import android.media.AudioAttributes
import android.media.AudioDeviceInfo
import android.media.AudioFocusRequest
import android.media.AudioManager
import android.media.MediaRecorder
import android.os.Build
import org.webrtc.AudioSource
import org.webrtc.AudioTrack
import org.webrtc.Camera2Enumerator
import org.webrtc.DataChannel
import org.webrtc.DefaultVideoDecoderFactory
import org.webrtc.DefaultVideoEncoderFactory
import org.webrtc.EglBase
import org.webrtc.IceCandidate
import org.webrtc.MediaConstraints
import org.webrtc.MediaStream
import org.webrtc.PeerConnection
import org.webrtc.PeerConnectionFactory
import org.webrtc.RtpReceiver
import org.webrtc.SdpObserver
import org.webrtc.SessionDescription
import org.webrtc.SurfaceTextureHelper
import org.webrtc.SurfaceViewRenderer
import org.webrtc.VideoCapturer
import org.webrtc.VideoSource
import org.webrtc.VideoTrack
import org.webrtc.audio.JavaAudioDeviceModule
import uz.socialmvp.app.data.model.IceServerDto

class WebRtcClientHelper(private val context: Context) {

    val eglBase: EglBase = EglBase.create()
    private val appContext = context.applicationContext
    private val audioManager = appContext.getSystemService(Context.AUDIO_SERVICE) as AudioManager
    private val audioDeviceModule: JavaAudioDeviceModule
    private val factory: PeerConnectionFactory

    private var videoCapturer: VideoCapturer? = null
    private var surfaceTextureHelper: SurfaceTextureHelper? = null
    private var audioSource: AudioSource? = null
    private var videoSource: VideoSource? = null

    private var audioRoutingActive = false
    private var prevAudioMode = AudioManager.MODE_NORMAL
    private var prevSpeakerOn = false
    private var focusRequest: AudioFocusRequest? = null
    private val remoteAudioTracks = mutableListOf<AudioTrack>()

    var localAudioTrack: AudioTrack? = null
        private set
    var localVideoTrack: VideoTrack? = null
        private set

    init {
        PeerConnectionFactory.initialize(
            PeerConnectionFactory.InitializationOptions.builder(appContext)
                .createInitializationOptions()
        )
        val audioAttrs = AudioAttributes.Builder()
            .setUsage(AudioAttributes.USAGE_VOICE_COMMUNICATION)
            .setContentType(AudioAttributes.CONTENT_TYPE_SPEECH)
            .build()
        audioDeviceModule = JavaAudioDeviceModule.builder(appContext)
            .setAudioSource(MediaRecorder.AudioSource.VOICE_COMMUNICATION)
            .setAudioAttributes(audioAttrs)
            .setUseHardwareAcousticEchoCanceler(JavaAudioDeviceModule.isBuiltInAcousticEchoCancelerSupported())
            .setUseHardwareNoiseSuppressor(JavaAudioDeviceModule.isBuiltInNoiseSuppressorSupported())
            .createAudioDeviceModule()

        factory = PeerConnectionFactory.builder()
            .setAudioDeviceModule(audioDeviceModule)
            .setVideoEncoderFactory(DefaultVideoEncoderFactory(eglBase.eglBaseContext, true, true))
            .setVideoDecoderFactory(DefaultVideoDecoderFactory(eglBase.eglBaseContext))
            .createPeerConnectionFactory()
    }

    fun startAudioRouting(speakerOn: Boolean) {
        if (!audioRoutingActive) {
            prevAudioMode = audioManager.mode
            @Suppress("DEPRECATION")
            prevSpeakerOn = audioManager.isSpeakerphoneOn
            audioRoutingActive = true

            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                val attrs = AudioAttributes.Builder()
                    .setUsage(AudioAttributes.USAGE_VOICE_COMMUNICATION)
                    .setContentType(AudioAttributes.CONTENT_TYPE_SPEECH)
                    .build()
                val req = AudioFocusRequest.Builder(AudioManager.AUDIOFOCUS_GAIN_TRANSIENT)
                    .setAudioAttributes(attrs)
                    .build()
                focusRequest = req
                audioManager.requestAudioFocus(req)
            } else {
                @Suppress("DEPRECATION")
                audioManager.requestAudioFocus(
                    null,
                    AudioManager.STREAM_VOICE_CALL,
                    AudioManager.AUDIOFOCUS_GAIN_TRANSIENT
                )
            }
        }
        audioManager.mode = AudioManager.MODE_IN_COMMUNICATION
        setSpeakerphone(speakerOn)
    }

    fun setSpeakerphone(speakerOn: Boolean): Boolean {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            val targetType = if (speakerOn) {
                AudioDeviceInfo.TYPE_BUILTIN_SPEAKER
            } else {
                AudioDeviceInfo.TYPE_BUILTIN_EARPIECE
            }
            val device = audioManager.availableCommunicationDevices.firstOrNull { it.type == targetType }
            if (device != null) {
                audioManager.setCommunicationDevice(device)
            } else if (!speakerOn) {
                audioManager.clearCommunicationDevice()
            }
        }
        @Suppress("DEPRECATION")
        audioManager.isSpeakerphoneOn = speakerOn
        return speakerOn
    }

    fun stopAudioRouting() {
        if (!audioRoutingActive) return
        audioRoutingActive = false
        runCatching {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                audioManager.clearCommunicationDevice()
            }
            @Suppress("DEPRECATION")
            audioManager.isSpeakerphoneOn = prevSpeakerOn
            audioManager.mode = prevAudioMode
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                focusRequest?.let { audioManager.abandonAudioFocusRequest(it) }
                focusRequest = null
            } else {
                @Suppress("DEPRECATION")
                audioManager.abandonAudioFocus(null)
            }
        }
    }

    fun setMicrophoneMuted(muted: Boolean) {
        localAudioTrack?.setEnabled(!muted)
        audioDeviceModule.setMicrophoneMute(muted)
    }

    fun startLocalMedia(enableVideo: Boolean, localRenderer: SurfaceViewRenderer?) {
        val audioConstraints = MediaConstraints().apply {
            mandatory.add(MediaConstraints.KeyValuePair("googEchoCancellation", "true"))
            mandatory.add(MediaConstraints.KeyValuePair("googAutoGainControl", "true"))
            mandatory.add(MediaConstraints.KeyValuePair("googNoiseSuppression", "true"))
            mandatory.add(MediaConstraints.KeyValuePair("googHighpassFilter", "true"))
        }
        audioSource = factory.createAudioSource(audioConstraints)
        localAudioTrack = factory.createAudioTrack("ARDAMSa0", audioSource)
        localAudioTrack?.setEnabled(true)
        localAudioTrack?.setVolume(1.0)
        audioDeviceModule.setMicrophoneMute(false)

        if (!enableVideo) return

        val enumerator = Camera2Enumerator(context)
        val deviceName = enumerator.deviceNames.firstOrNull { enumerator.isFrontFacing(it) }
            ?: enumerator.deviceNames.firstOrNull()
            ?: return

        videoCapturer = enumerator.createCapturer(deviceName, null) ?: return
        surfaceTextureHelper = SurfaceTextureHelper.create("CaptureThread", eglBase.eglBaseContext)
        videoSource = factory.createVideoSource(videoCapturer!!.isScreencast)
        videoCapturer?.initialize(surfaceTextureHelper, context, videoSource?.capturerObserver)
        videoCapturer?.startCapture(720, 1280, 24)

        localVideoTrack = factory.createVideoTrack("ARDAMSv0", videoSource)
        localVideoTrack?.setEnabled(true)
        localRenderer?.let { localVideoTrack?.addSink(it) }
    }

    fun createPeerConnection(
        iceServersDto: List<IceServerDto>,
        onIceCandidate: (IceCandidate) -> Unit,
        onRemoteVideoTrack: ((VideoTrack) -> Unit)? = null,
        onConnectionChange: ((PeerConnection.IceConnectionState) -> Unit)? = null,
        onRemoteAudioTrack: ((AudioTrack) -> Unit)? = null
    ): PeerConnection? {
        val iceServers = iceServersDto.map { dto ->
            val builder = PeerConnection.IceServer.builder(dto.urls)
            if (!dto.username.isNullOrBlank() && !dto.credential.isNullOrBlank()) {
                builder.setUsername(dto.username).setPassword(dto.credential)
            }
            builder.createIceServer()
        }.ifEmpty {
            listOf(PeerConnection.IceServer.builder("stun:stun.l.google.com:19302").createIceServer())
        }

        val rtcConfig = PeerConnection.RTCConfiguration(iceServers).apply {
            sdpSemantics = PeerConnection.SdpSemantics.UNIFIED_PLAN
        }

        val pc = factory.createPeerConnection(rtcConfig, object : PeerConnection.Observer {
            override fun onIceCandidate(candidate: IceCandidate) = onIceCandidate(candidate)
            override fun onIceConnectionChange(state: PeerConnection.IceConnectionState) {
                onConnectionChange?.invoke(state)
            }
            override fun onAddTrack(receiver: RtpReceiver, streams: Array<out MediaStream>) {
                when (val track = receiver.track()) {
                    is AudioTrack -> {
                        track.setEnabled(true)
                        track.setVolume(1.0)
                        synchronized(remoteAudioTracks) {
                            if (remoteAudioTracks.none { it === track }) {
                                remoteAudioTracks.add(track)
                            }
                        }
                        onRemoteAudioTrack?.invoke(track)
                    }
                    is VideoTrack -> {
                        onRemoteVideoTrack?.invoke(track)
                    }
                }
            }
            override fun onSignalingChange(s: PeerConnection.SignalingState) {}
            override fun onIceConnectionReceivingChange(b: Boolean) {}
            override fun onIceGatheringChange(s: PeerConnection.IceGatheringState) {}
            override fun onIceCandidatesRemoved(c: Array<out IceCandidate>) {}
            override fun onAddStream(stream: MediaStream) {
                stream.audioTracks?.forEach { at ->
                    at.setEnabled(true)
                    at.setVolume(1.0)
                    onRemoteAudioTrack?.invoke(at)
                }
            }
            override fun onRemoveStream(stream: MediaStream) {}
            override fun onDataChannel(dc: DataChannel) {}
            override fun onRenegotiationNeeded() {}
        })

        localAudioTrack?.let { pc?.addTrack(it, listOf("localStream")) }
        localVideoTrack?.let { pc?.addTrack(it, listOf("localStream")) }
        return pc
    }

    fun release() {
        stopAudioRouting()
        runCatching { videoCapturer?.stopCapture() }
        videoCapturer?.dispose()
        videoCapturer = null
        surfaceTextureHelper?.dispose()
        surfaceTextureHelper = null
        synchronized(remoteAudioTracks) {
            remoteAudioTracks.clear()
        }
        localAudioTrack?.dispose()
        localVideoTrack?.dispose()
        audioSource?.dispose()
        videoSource?.dispose()
        factory.dispose()
        audioDeviceModule.release()
        eglBase.release()
    }
}

open class SimpleSdpObserver(
    private val onCreateSuccessCallback: ((SessionDescription) -> Unit)? = null,
    private val onSetSuccessCallback: (() -> Unit)? = null
) : SdpObserver {
    override fun onCreateSuccess(sdp: SessionDescription) {
        onCreateSuccessCallback?.invoke(sdp)
    }
    override fun onSetSuccess() {
        onSetSuccessCallback?.invoke()
    }
    override fun onCreateFailure(error: String?) {}
    override fun onSetFailure(error: String?) {}
}
