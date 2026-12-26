package uz.socialmvp.app.ui.rtc

import android.Manifest
import android.content.pm.PackageManager
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.google.gson.Gson
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import org.webrtc.IceCandidate
import org.webrtc.MediaConstraints
import org.webrtc.PeerConnection
import org.webrtc.SessionDescription
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.DonateStreamRequest
import uz.socialmvp.app.data.model.IceServerDto
import uz.socialmvp.app.data.model.LiveCommentDto
import uz.socialmvp.app.data.model.LiveStreamInfo
import uz.socialmvp.app.data.model.RtcSignalDto
import uz.socialmvp.app.data.model.RtcSignalRequest
import uz.socialmvp.app.data.model.SendGiftRequest
import uz.socialmvp.app.data.model.StreamAssignModRequest
import uz.socialmvp.app.data.model.StreamCommentRequest
import uz.socialmvp.app.data.model.StreamDeleteCommentRequest
import uz.socialmvp.app.data.model.StreamIdRequest
import uz.socialmvp.app.data.model.StreamKickUserRequest
import uz.socialmvp.app.data.model.StreamPvpVoteRequest
import uz.socialmvp.app.data.model.StreamSaveVodRequest
import uz.socialmvp.app.data.model.StreamStartRequest
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.ui.common.showGiftCelebration
import uz.socialmvp.app.ui.shop.ShopStyleHelper
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityLiveStreamBinding
import uz.socialmvp.app.databinding.ItemAdminRowBinding
import uz.socialmvp.app.databinding.ItemListCardBinding
import uz.socialmvp.app.rtc.SimpleSdpObserver
import uz.socialmvp.app.rtc.WebRtcClientHelper

class LiveStreamActivity : AppCompatActivity() {

    private lateinit var binding: ActivityLiveStreamBinding
    private lateinit var tokenManager: TokenManager
    private var rtcHelper: WebRtcClientHelper? = null
    private var secondRendererInited = false
    private val gson = Gson()

    private var activeStreamId = 0
    private var pendingJoinPvpStreamId = 0
    private var hostId = 0
    private var challengerId = 0
    private var connectedChallengerId = 0
    private var isHost = false
    private var isChallenger = false
    private var isModerator = false
    private var isScreenSharing = false
    private var lastSignalId = 0L
    private var lastCommentId = 0
    private var lastGiftId = 0L
    private var iceServers = emptyList<IceServerDto>()

    private val hostPeers = mutableMapOf<Int, PeerConnection>()
    private val hostIceQueues = mutableMapOf<Int, MutableList<IceCandidate>>()
    private val challengerPeers = mutableMapOf<Int, PeerConnection>()
    private val challengerIceQueues = mutableMapOf<Int, MutableList<IceCandidate>>()

    private var viewerPc: PeerConnection? = null
    private val viewerIceQueue = mutableListOf<IceCandidate>()
    private var viewerChallengerPc: PeerConnection? = null
    private val viewerChallengerIceQueue = mutableListOf<IceCandidate>()

    private val streamAdapter = StreamListAdapter { info ->
        if (info.isTicketLocked) {
            showBuyTicketDialog(info)
        } else {
            joinAsViewer(info.id)
        }
    }
    private val liveComments = mutableListOf<String>()
    private val recentCommentObjs = mutableListOf<LiveCommentDto>()

    private val permLauncher =
        registerForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { grants ->
            if (grants.values.all { it }) {
                val pending = pendingJoinPvpStreamId
                pendingJoinPvpStreamId = 0
                if (pending > 0) {
                    joinAsChallenger(pending)
                } else {
                    beginBroadcast(binding.etStreamTitle.text?.toString().orEmpty())
                }
            } else {
                pendingJoinPvpStreamId = 0
                Toast.makeText(this, "Efir uchun kamera va mikrofon ruxsati kerak", Toast.LENGTH_SHORT).show()
            }
        }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityLiveStreamBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener { finish() }

        binding.recyclerStreams.layoutManager = LinearLayoutManager(this)
        binding.recyclerStreams.adapter = streamAdapter

        binding.btnStartStream.setOnClickListener {
            pendingJoinPvpStreamId = 0
            val missing = requiredPermissionsMissing()
            if (missing.isEmpty()) {
                beginBroadcast(binding.etStreamTitle.text?.toString().orEmpty())
            } else {
                permLauncher.launch(missing)
            }
        }

        binding.btnJoinPvpStage.setOnClickListener {
            val sid = activeStreamId
            if (sid <= 0) return@setOnClickListener
            val missing = requiredPermissionsMissing()
            if (missing.isEmpty()) {
                joinAsChallenger(sid)
            } else {
                pendingJoinPvpStreamId = sid
                permLauncher.launch(missing)
            }
        }

        binding.btnVoteHost.setOnClickListener { sendPvpVote("host", 5) }
        binding.btnVoteChallenger.setOnClickListener { sendPvpVote("challenger", 5) }
        binding.btnSendLiveGift.setOnClickListener { showLiveGiftDialog() }
        binding.btnDonateLiveGoal.setOnClickListener { showDonateGoalDialog() }
        binding.btnPvpRematch.setOnClickListener { triggerRematch() }
        binding.btnToggleScreenShare.setOnClickListener { toggleScreenShareState() }
        binding.btnAssignLiveMod.setOnClickListener { showAssignModDialog() }
        binding.btnModerateLiveChat.setOnClickListener { showModerationDialog() }
        binding.btnSaveLiveVod.setOnClickListener { showSaveVodDialog() }
        binding.btnRefreshStreams.setOnClickListener { loadStreams() }
        binding.btnEndOrLeaveLive.setOnClickListener { exitLiveStage() }
        binding.btnSendLiveComment.setOnClickListener { sendLiveComment() }

        loadStreams()
    }

    private fun requiredPermissionsMissing(): Array<String> =
        listOf(Manifest.permission.CAMERA, Manifest.permission.RECORD_AUDIO).filter {
            ContextCompat.checkSelfPermission(this, it) != PackageManager.PERMISSION_GRANTED
        }.toTypedArray()

    private fun loadStreams() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getStreams()
                streamAdapter.submit(res.streams)
            }
        }
    }

    private fun ensureRtcInit(mirrorPrimary: Boolean) {
        if (rtcHelper == null) {
            rtcHelper = WebRtcClientHelper(this).also { helper ->
                helper.startAudioRouting(true)
                binding.liveVideoView.init(helper.eglBase.eglBaseContext, null)
                binding.liveVideoView.setMirror(mirrorPrimary)
            }
        } else {
            binding.liveVideoView.setMirror(mirrorPrimary)
        }
        if (!secondRendererInited) {
            rtcHelper?.let {
                binding.liveChallengerVideoView.init(it.eglBase.eglBaseContext, null)
                secondRendererInited = true
            }
        }
    }

    private fun beginBroadcast(rawTitle: String) {
        val title = rawTitle.trim().ifBlank { "Jonli efir" }
        val mode = if (binding.swPvpMode.isChecked) "pvp" else "solo"
        val ticketPrice = (binding.etStreamTicketPrice.text?.toString()?.toLongOrNull() ?: 0L).coerceAtLeast(0L)
        val goalTitle = binding.etStreamGoalTitle.text?.toString()?.trim()?.takeIf { it.isNotEmpty() }
        val goalTarget = (binding.etStreamGoalTarget.text?.toString()?.toLongOrNull() ?: 0L).coerceAtLeast(0L)
        ensureRtcInit(mirrorPrimary = true)
        rtcHelper?.startLocalMedia(true, binding.liveVideoView)

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.startStream(
                    request = StreamStartRequest(
                        title = title,
                        streamMode = mode,
                        pvpDurationSec = 180,
                        ticketPriceUzs = ticketPrice,
                        goalTitle = if (goalTarget >= 1000) (goalTitle ?: "Jonli efir maqsadi") else null,
                        goalTargetUzs = if (goalTarget >= 1000) goalTarget else 0L
                    )
                )
                activeStreamId = res.stream.id
                hostId = res.stream.hostId
                challengerId = res.stream.challengerId ?: 0
                isHost = true
                isChallenger = false
                iceServers = res.iceServers

                showLiveStage(res.stream)
                startPolling()
            } catch (e: Exception) {
                Toast.makeText(this@LiveStreamActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                exitLiveStage(notify = false)
            }
        }
    }

    private fun joinAsChallenger(streamId: Int) {
        viewerPc?.close()
        viewerPc = null
        viewerIceQueue.clear()
        cleanupViewerChallenger()

        ensureRtcInit(mirrorPrimary = false)
        binding.liveChallengerVideoView.visibility = View.VISIBLE
        binding.liveChallengerVideoView.setMirror(true)
        rtcHelper?.startLocalMedia(true, binding.liveChallengerVideoView)

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.joinPvpStream(request = StreamIdRequest(streamId))
                activeStreamId = res.stream.id
                hostId = res.stream.hostId
                challengerId = res.stream.challengerId ?: 0
                isHost = false
                isChallenger = true
                iceServers = res.iceServers

                viewerPc = rtcHelper?.createPeerConnection(
                    iceServersDto = iceServers,
                    onIceCandidate = { cand -> sendIceSignal(hostId, cand) },
                    onRemoteVideoTrack = { track ->
                        runOnUiThread { track.addSink(binding.liveVideoView) }
                    }
                )

                showLiveStage(res.stream)
                startPolling()
                Toast.makeText(this@LiveStreamActivity, "⚔️ PvP jangiga qo'shildingiz!", Toast.LENGTH_SHORT).show()
            } catch (e: Exception) {
                Toast.makeText(this@LiveStreamActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun joinAsViewer(streamId: Int) {
        ensureRtcInit(mirrorPrimary = false)
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.joinStream(request = StreamIdRequest(streamId))
                activeStreamId = res.stream.id
                hostId = res.stream.hostId
                challengerId = res.stream.challengerId ?: 0
                isHost = res.stream.isHost
                isChallenger = res.stream.isChallenger
                iceServers = res.iceServers

                viewerPc = rtcHelper?.createPeerConnection(
                    iceServersDto = iceServers,
                    onIceCandidate = { cand -> sendIceSignal(hostId, cand) },
                    onRemoteVideoTrack = { track ->
                        runOnUiThread { track.addSink(binding.liveVideoView) }
                    }
                )

                showLiveStage(res.stream)
                if (!isHost && !isChallenger && challengerId > 0) {
                    connectViewerToChallenger(challengerId)
                }
                startPolling()
            } catch (e: Exception) {
                Toast.makeText(this@LiveStreamActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun connectViewerToChallenger(targetChallengerId: Int) {
        if (targetChallengerId <= 0 || connectedChallengerId == targetChallengerId) return
        cleanupViewerChallenger()
        connectedChallengerId = targetChallengerId

        val api = RetrofitClient.getApiService(tokenManager)
        viewerChallengerPc = rtcHelper?.createPeerConnection(
            iceServersDto = iceServers,
            onIceCandidate = { cand -> sendIceSignal(targetChallengerId, cand) },
            onRemoteVideoTrack = { track ->
                runOnUiThread {
                    binding.liveChallengerVideoView.visibility = View.VISIBLE
                    track.addSink(binding.liveChallengerVideoView)
                }
            }
        )

        val joinPayload = gson.toJson(mapOf("viewer_id" to tokenManager.getUserId(), "role" to "viewer"))
        lifecycleScope.launch {
            runCatching {
                api.sendRtcSignal(request = RtcSignalRequest("stream", activeStreamId, targetChallengerId, "join", joinPayload))
            }
        }
    }

    private fun cleanupViewerChallenger() {
        viewerChallengerPc?.close()
        viewerChallengerPc = null
        viewerChallengerIceQueue.clear()
        connectedChallengerId = 0
    }

    private fun sendIceSignal(targetId: Int, cand: IceCandidate) {
        val api = RetrofitClient.getApiService(tokenManager)
        val json = gson.toJson(
            mapOf("sdpMid" to cand.sdpMid, "sdpMLineIndex" to cand.sdpMLineIndex, "candidate" to cand.sdp)
        )
        lifecycleScope.launch {
            runCatching {
                api.sendRtcSignal(request = RtcSignalRequest("stream", activeStreamId, targetId, "ice", json))
            }
        }
    }

    private fun showLiveStage(stream: LiveStreamInfo) {
        binding.lobbySection.visibility = View.GONE
        binding.liveStageSection.visibility = View.VISIBLE
        liveComments.clear()
        recentCommentObjs.clear()
        binding.tvLiveComments.text = ""
        syncPvpHud(stream)
    }

    private fun syncPvpHud(stream: LiveStreamInfo) {
        challengerId = stream.challengerId ?: 0
        isModerator = stream.isModerator || isHost
        isScreenSharing = stream.screenSharing
        val isPvp = stream.streamMode == "pvp"
        val hostTag = "@${stream.hostUsername ?: "host"}"
        val oppTag = if (challengerId > 0) "@${stream.challengerUsername ?: "raqib"}" else "Raqib kutilmoqda"
        val screenBadge = if (stream.screenSharing) " • 🖥 Ekran" else ""

        binding.tvLiveTitle.text = (if (isPvp) "⚔️ ${stream.title} ($hostTag vs $oppTag)" else "${stream.title} • $hostTag") + screenBadge
        binding.tvLiveViewers.text = "👁 ${stream.viewersCount}"

        binding.llPvpHud.visibility = if (isPvp) View.VISIBLE else View.GONE
        binding.liveChallengerVideoView.visibility = if (isPvp && challengerId > 0) View.VISIBLE else View.GONE
        binding.btnJoinPvpStage.visibility = if (isPvp && challengerId == 0 && !isHost && !isChallenger) View.VISIBLE else View.GONE
        binding.btnSendLiveGift.visibility = if (!isHost) View.VISIBLE else View.GONE
        binding.btnDonateLiveGoal.visibility = if (!isHost && stream.goalTargetUzs > 0) View.VISIBLE else View.GONE
        binding.btnToggleScreenShare.visibility = if (isHost) View.VISIBLE else View.GONE
        binding.btnToggleScreenShare.text = if (stream.screenSharing) "⏹ Ekran" else "🖥 Ekran"
        binding.btnAssignLiveMod.visibility = if (isHost) View.VISIBLE else View.GONE
        binding.btnModerateLiveChat.visibility = if (isHost || isModerator) View.VISIBLE else View.GONE
        binding.btnSaveLiveVod.visibility = if (isHost) View.VISIBLE else View.GONE
        if (stream.goalTargetUzs > 0) {
            binding.llLiveGoalHud.visibility = View.VISIBLE
            val pct = stream.goalPercent.coerceIn(0, 100)
            binding.tvLiveGoalTitle.text = "🎯 ${stream.goalTitle ?: "Jonli efir maqsadi"} • $pct%"
            binding.pbLiveGoal.progress = pct
            binding.tvLiveGoalAmounts.text = "${stream.goalCurrentUzs} / ${stream.goalTargetUzs} so'm"
        } else {
            binding.llLiveGoalHud.visibility = View.GONE
        }
        binding.llPvpActions.visibility = if (isPvp && stream.pvpStatus == "active" && !isHost && !isChallenger) View.VISIBLE else View.GONE
        binding.btnPvpRematch.visibility = if (isPvp && challengerId > 0 && (isHost || isChallenger) && stream.pvpStatus != "waiting") View.VISIBLE else View.GONE
        binding.btnEndOrLeaveLive.text = if (isHost) "Efirni tugatish" else if (isChallenger) "Jangdan chiqish" else "Efirdan chiqish"

        if (isPvp) {
            binding.tvPvpTeamA.text = "$hostTag (${stream.hostScore})"
            binding.tvPvpTeamB.text = "$oppTag (${stream.challengerScore})"
            val m = stream.remainingSec / 60
            val s = stream.remainingSec % 60
            binding.tvPvpTimer.text = when (stream.pvpStatus) {
                "active" -> String.format("⏱ %02d:%02d", m, s)
                "finished" -> "🏁 ${stream.pvpWinner.uppercase()}"
                else -> "⏳ Kutilmoqda"
            }
            val total = stream.hostScore + stream.challengerScore
            val pct = if (total == 0) 50 else ((stream.hostScore * 100) / total).coerceIn(10, 90)
            binding.pbPvpScore.progress = pct
        }
    }

    private fun sendPvpVote(side: String, points: Int) {
        if (activeStreamId <= 0) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.votePvpStream(request = StreamPvpVoteRequest(activeStreamId, side, points))
                syncPvpHud(res.stream)
            }.onFailure {
                Toast.makeText(this@LiveStreamActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun triggerRematch() {
        if (activeStreamId <= 0) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.rematchPvpStream(request = StreamIdRequest(activeStreamId))
                syncPvpHud(res.stream)
                Toast.makeText(this@LiveStreamActivity, "🔄 Yangi PvP raundi!", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun startPolling() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            while (isActive && activeStreamId > 0) {
                delay(1000)
                runCatching {
                    val res = api.pollStream(
                        streamId = activeStreamId,
                        afterId = lastSignalId,
                        afterCommentId = lastCommentId,
                        afterGiftId = lastGiftId
                    )
                    if (res.stream.status != "live") {
                        Toast.makeText(this@LiveStreamActivity, "Efir yakunlandi", Toast.LENGTH_SHORT).show()
                        exitLiveStage(notify = false)
                        return@launch
                    }
                    syncPvpHud(res.stream)

                    if (!isHost && !isChallenger) {
                        val nextChal = res.stream.challengerId ?: 0
                        if (nextChal > 0 && connectedChallengerId != nextChal) {
                            connectViewerToChallenger(nextChal)
                        } else if (nextChal == 0 && connectedChallengerId > 0) {
                            cleanupViewerChallenger()
                        }
                    }

                    res.comments.forEach { c ->
                        lastCommentId = maxOf(lastCommentId, c.id)
                        recentCommentObjs.add(c)
                        if (recentCommentObjs.size > 40) recentCommentObjs.removeAt(0)
                        liveComments.add("@${c.username}: ${c.content}")
                    }
                    binding.etLiveComment.hint = if (res.isMuted) "🔇 Siz chatdan o'chirilgansiz" else "Efirga izoh..."
                    if (res.comments.isNotEmpty()) {
                        binding.tvLiveComments.text = liveComments.takeLast(12).joinToString("\n")
                    }
                    res.gifts.forEach { g ->
                        if (g.id > lastGiftId) {
                            lastGiftId = g.id
                            val gifPath = g.gifUrl?.takeIf { it.isNotBlank() }
                                ?: ShopStyleHelper.giftGifAssetPath(g.giftCode.ifBlank { g.giftEmoji })
                            val resolvedGif = RetrofitClient.resolveUrl(gifPath, tokenManager)
                            showGiftCelebration(
                                gifUrl = resolvedGif,
                                emoji = g.giftEmoji,
                                title = "@${g.senderUsername} → @${g.recipientUsername}",
                                subtitle = "${g.giftEmoji} ${g.quantity}× ${g.giftName}"
                            )
                        }
                    }
                    res.signals.forEach { handleSignal(it) }
                }.onFailure { err ->
                    val msg = RetrofitClient.parseError(err)
                    if (msg.contains("chiqaril", ignoreCase = true) || err.message?.contains("403") == true) {
                        Toast.makeText(this@LiveStreamActivity, msg, Toast.LENGTH_LONG).show()
                        exitLiveStage(notify = false)
                    }
                }
            }
        }
    }

    private fun toggleScreenShareState() {
        val sid = activeStreamId
        if (sid <= 0) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.toggleStreamScreen(request = StreamIdRequest(sid))
                res.stream?.let { syncPvpHud(it) }
                Toast.makeText(
                    this@LiveStreamActivity,
                    if (res.screenSharing) "🖥 Ekran ulashish holati yoqildi" else "📷 Kamera holatiga qaytildi",
                    Toast.LENGTH_SHORT
                ).show()
            }.onFailure {
                Toast.makeText(this@LiveStreamActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showAssignModDialog() {
        val sid = activeStreamId
        if (sid <= 0) return
        val et = android.widget.EditText(this).apply { hint = "@username (masalan: ali)" }
        androidx.appcompat.app.AlertDialog.Builder(this)
            .setTitle("🛡 Moderator tayinlash")
            .setView(et)
            .setPositiveButton("Tayinlash") { _, _ ->
                val uname = et.text.toString().trim().removePrefix("@")
                if (uname.isEmpty()) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.assignStreamMod(request = StreamAssignModRequest(sid, uname))
                        Toast.makeText(this@LiveStreamActivity, res.message ?: "Moderator tayinlandi!", Toast.LENGTH_SHORT).show()
                    }.onFailure {
                        Toast.makeText(this@LiveStreamActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showModerationDialog() {
        val sid = activeStreamId
        if (sid <= 0) return
        if (recentCommentObjs.isEmpty()) {
            Toast.makeText(this, "Hali moderatsiya uchun izohlar yo'q", Toast.LENGTH_SHORT).show()
            return
        }
        val list = recentCommentObjs.reversed()
        val labels = list.map { "@${it.username}: ${it.content}" }.toTypedArray()
        androidx.appcompat.app.AlertDialog.Builder(this)
            .setTitle("🧹 Izohni boshqarish")
            .setItems(labels) { _, idx ->
                val target = list[idx]
                val api = RetrofitClient.getApiService(tokenManager)
                showModernBottomSheet(
                    title = "@${target.username}",
                    subtitle = target.content,
                    actions = listOf(
                        SheetAction("🗑", "Izohni o'chirish") {
                            lifecycleScope.launch {
                                runCatching {
                                    api.deleteStreamComment(request = StreamDeleteCommentRequest(sid, target.id))
                                    recentCommentObjs.removeAll { it.id == target.id }
                                    Toast.makeText(this@LiveStreamActivity, "Izoh o'chirildi", Toast.LENGTH_SHORT).show()
                                }
                            }
                        },
                        SheetAction("🔇", "Chatdan o'chirish (Mute)") {
                            lifecycleScope.launch {
                                runCatching {
                                    val r = api.kickStreamUser(request = StreamKickUserRequest(sid, target.userId, "mute"))
                                    Toast.makeText(this@LiveStreamActivity, r.message ?: "Mute qilindi", Toast.LENGTH_SHORT).show()
                                }.onFailure { Toast.makeText(this@LiveStreamActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show() }
                            }
                        },
                        SheetAction("⛔", "Efirdan chiqarish (Kick)", isDestructive = true) {
                            lifecycleScope.launch {
                                runCatching {
                                    val r = api.kickStreamUser(request = StreamKickUserRequest(sid, target.userId, "kick"))
                                    Toast.makeText(this@LiveStreamActivity, r.message ?: "Efirdan chiqarildi", Toast.LENGTH_SHORT).show()
                                }.onFailure { Toast.makeText(this@LiveStreamActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show() }
                            }
                        }
                    )
                )
            }
            .setNegativeButton("Yopish", null)
            .show()
    }

    private fun showSaveVodDialog() {
        val sid = activeStreamId
        if (sid <= 0) return
        val et = android.widget.EditText(this).apply { hint = "VOD yozuvi sarlavhasi (ixtiyoriy)" }
        androidx.appcompat.app.AlertDialog.Builder(this)
            .setTitle("💾 Efir yozuvini lentaga saqlash")
            .setView(et)
            .setPositiveButton("Saqlash") { _, _ ->
                val cap = et.text.toString().trim().takeIf { it.isNotEmpty() }
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.saveStreamVod(request = StreamSaveVodRequest(sid, cap))
                        Toast.makeText(this@LiveStreamActivity, res.message ?: "VOD lentaga joylandi!", Toast.LENGTH_LONG).show()
                    }.onFailure {
                        Toast.makeText(this@LiveStreamActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun createOutboundPeer(
        peerMap: MutableMap<Int, PeerConnection>,
        iceMap: MutableMap<Int, MutableList<IceCandidate>>,
        targetUid: Int
    ) {
        if (peerMap.size >= 15) return
        peerMap[targetUid]?.close()
        iceMap[targetUid] = mutableListOf()
        val api = RetrofitClient.getApiService(tokenManager)
        val pc = rtcHelper?.createPeerConnection(
            iceServersDto = iceServers,
            onIceCandidate = { cand -> sendIceSignal(targetUid, cand) },
            onRemoteVideoTrack = { track ->
                if (isHost && targetUid == challengerId) {
                    runOnUiThread {
                        binding.liveChallengerVideoView.visibility = View.VISIBLE
                        track.addSink(binding.liveChallengerVideoView)
                    }
                }
            }
        ) ?: return
        peerMap[targetUid] = pc
        pc.createOffer(SimpleSdpObserver(onCreateSuccessCallback = { offer ->
            pc.setLocalDescription(SimpleSdpObserver(), offer)
            val json = gson.toJson(mapOf("type" to "offer", "sdp" to offer.description))
            lifecycleScope.launch {
                runCatching {
                    api.sendRtcSignal(request = RtcSignalRequest("stream", activeStreamId, targetUid, "offer", json))
                }
            }
        }), MediaConstraints())
    }

    private fun handleSignal(sig: RtcSignalDto) {
        lastSignalId = maxOf(lastSignalId, sig.id)
        val map = runCatching { gson.fromJson(sig.payload, Map::class.java) }.getOrNull() ?: emptyMap<String, Any>()
        val api = RetrofitClient.getApiService(tokenManager)
        val peerUid = sig.senderId

        if (isHost) {
            when (sig.signalType) {
                "join" -> {
                    if (map["role"] == "challenger") {
                        challengerId = (map["challenger_id"] as? Number)?.toInt() ?: peerUid
                    }
                    createOutboundPeer(hostPeers, hostIceQueues, peerUid)
                }
                "answer" -> {
                    val sdp = map["sdp"] as? String ?: return
                    val pc = hostPeers[peerUid] ?: return
                    pc.setRemoteDescription(SimpleSdpObserver(onSetSuccessCallback = {
                        hostIceQueues[peerUid]?.forEach { pc.addIceCandidate(it) }
                        hostIceQueues[peerUid]?.clear()
                    }), SessionDescription(SessionDescription.Type.ANSWER, sdp))
                }
                "ice" -> {
                    val pc = hostPeers[peerUid] ?: return
                    val ice = parseIce(map) ?: return
                    if (pc.remoteDescription != null) pc.addIceCandidate(ice)
                    else hostIceQueues[peerUid]?.add(ice)
                }
                "leave" -> {
                    hostPeers.remove(peerUid)?.close()
                    hostIceQueues.remove(peerUid)
                }
            }
        } else if (isChallenger) {
            if (peerUid == hostId) {
                val pc = viewerPc ?: return
                if (sig.signalType == "offer") {
                    val sdp = map["sdp"] as? String ?: return
                    pc.setRemoteDescription(SimpleSdpObserver(onSetSuccessCallback = {
                        viewerIceQueue.forEach { pc.addIceCandidate(it) }
                        viewerIceQueue.clear()
                        pc.createAnswer(SimpleSdpObserver(onCreateSuccessCallback = { ans ->
                            pc.setLocalDescription(SimpleSdpObserver(), ans)
                            val json = gson.toJson(mapOf("type" to "answer", "sdp" to ans.description))
                            lifecycleScope.launch {
                                runCatching {
                                    api.sendRtcSignal(request = RtcSignalRequest("stream", activeStreamId, hostId, "answer", json))
                                }
                            }
                        }), MediaConstraints())
                    }), SessionDescription(SessionDescription.Type.OFFER, sdp))
                } else if (sig.signalType == "ice") {
                    val ice = parseIce(map) ?: return
                    if (pc.remoteDescription != null) pc.addIceCandidate(ice)
                    else viewerIceQueue.add(ice)
                }
            } else {
                when (sig.signalType) {
                    "join" -> createOutboundPeer(challengerPeers, challengerIceQueues, peerUid)
                    "answer" -> {
                        val sdp = map["sdp"] as? String ?: return
                        val pc = challengerPeers[peerUid] ?: return
                        pc.setRemoteDescription(SimpleSdpObserver(onSetSuccessCallback = {
                            challengerIceQueues[peerUid]?.forEach { pc.addIceCandidate(it) }
                            challengerIceQueues[peerUid]?.clear()
                        }), SessionDescription(SessionDescription.Type.ANSWER, sdp))
                    }
                    "ice" -> {
                        val pc = challengerPeers[peerUid] ?: return
                        val ice = parseIce(map) ?: return
                        if (pc.remoteDescription != null) pc.addIceCandidate(ice)
                        else challengerIceQueues[peerUid]?.add(ice)
                    }
                    "leave" -> {
                        challengerPeers.remove(peerUid)?.close()
                        challengerIceQueues.remove(peerUid)
                    }
                }
            }
        } else {
            val isFromChal = peerUid == connectedChallengerId && viewerChallengerPc != null
            val pc = if (isFromChal) viewerChallengerPc else viewerPc
            val queue = if (isFromChal) viewerChallengerIceQueue else viewerIceQueue
            val targetReply = if (isFromChal) connectedChallengerId else hostId
            pc ?: return

            when (sig.signalType) {
                "offer" -> {
                    val sdp = map["sdp"] as? String ?: return
                    pc.setRemoteDescription(SimpleSdpObserver(onSetSuccessCallback = {
                        queue.forEach { pc.addIceCandidate(it) }
                        queue.clear()
                        pc.createAnswer(SimpleSdpObserver(onCreateSuccessCallback = { ans ->
                            pc.setLocalDescription(SimpleSdpObserver(), ans)
                            val json = gson.toJson(mapOf("type" to "answer", "sdp" to ans.description))
                            lifecycleScope.launch {
                                runCatching {
                                    api.sendRtcSignal(request = RtcSignalRequest("stream", activeStreamId, targetReply, "answer", json))
                                }
                            }
                        }), MediaConstraints())
                    }), SessionDescription(SessionDescription.Type.OFFER, sdp))
                }
                "ice" -> {
                    val ice = parseIce(map) ?: return
                    if (pc.remoteDescription != null) pc.addIceCandidate(ice)
                    else queue.add(ice)
                }
            }
        }
    }

    private fun parseIce(map: Map<*, *>): IceCandidate? {
        val mid = map["sdpMid"] as? String ?: return null
        val idx = (map["sdpMLineIndex"] as? Number)?.toInt() ?: 0
        val cand = map["candidate"] as? String ?: return null
        return IceCandidate(mid, idx, cand)
    }

    private fun sendLiveComment() {
        val text = binding.etLiveComment.text?.toString()?.trim().orEmpty()
        if (text.isEmpty() || activeStreamId <= 0) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.postStreamComment(request = StreamCommentRequest(activeStreamId, text))
                binding.etLiveComment.text?.clear()
                lastCommentId = maxOf(lastCommentId, res.comment.id)
                liveComments.add("@${res.comment.username}: ${res.comment.content}")
                binding.tvLiveComments.text = liveComments.takeLast(12).joinToString("\n")
            }
        }
    }

    private fun exitLiveStage(notify: Boolean = true) {
        val sid = activeStreamId
        val wasHost = isHost
        val wasChallenger = isChallenger
        activeStreamId = 0
        isHost = false
        isChallenger = false
        isModerator = false
        isScreenSharing = false
        hostId = 0
        challengerId = 0
        lastSignalId = 0
        lastCommentId = 0
        lastGiftId = 0

        if (notify && sid > 0) {
            val api = RetrofitClient.getApiService(tokenManager)
            lifecycleScope.launch {
                runCatching {
                    when {
                        wasHost -> api.endStream(request = StreamIdRequest(sid))
                        wasChallenger -> api.leavePvpStream(request = StreamIdRequest(sid))
                        else -> api.leaveStream(request = StreamIdRequest(sid))
                    }
                }
            }
        }

        hostPeers.values.forEach { it.close() }
        hostPeers.clear()
        hostIceQueues.clear()
        challengerPeers.values.forEach { it.close() }
        challengerPeers.clear()
        challengerIceQueues.clear()
        viewerPc?.close()
        viewerPc = null
        viewerIceQueue.clear()
        cleanupViewerChallenger()

        binding.liveStageSection.visibility = View.GONE
        binding.lobbySection.visibility = View.VISIBLE
        loadStreams()
    }

    private fun showLiveGiftDialog() {
        val sid = activeStreamId
        if (sid <= 0) return
        val items = arrayOf(
            "🌹 Atirgul — 5 🪙 (500 so'm)",
            "☕ Qahva — 15 🪙 (1 500 so'm)",
            "🔥 Olov — 50 🪙 (5 000 so'm)",
            "🚀 Raketa — 150 🪙 (15 000 so'm)",
            "👑 Toj — 500 🪙 (50 000 so'm)"
        )
        val codes = arrayOf("rose", "coffee", "fire", "rocket", "crown")
        androidx.appcompat.app.AlertDialog.Builder(this)
            .setTitle("🎁 Sovg'a yuborish")
            .setItems(items) { _, idx ->
                if (challengerId > 0) {
                    val sides = arrayOf("🔵 @host (Team A)", "🔴 @raqib (Team B)")
                    androidx.appcompat.app.AlertDialog.Builder(this)
                        .setTitle("Kimga yuboramiz?")
                        .setItems(sides) { _, sIdx ->
                            sendLiveGift(sid, codes[idx], if (sIdx == 1) "challenger" else "host")
                        }
                        .show()
                } else {
                    sendLiveGift(sid, codes[idx], "host")
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun sendLiveGift(streamId: Int, giftCode: String, pvpSide: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.sendStreamGift(request = SendGiftRequest(streamId, giftCode, 1, pvpSide))
                res.gift?.let { g ->
                    lastGiftId = maxOf(lastGiftId, g.id)
                    val gifPath = g.gifUrl?.takeIf { it.isNotBlank() }
                        ?: ShopStyleHelper.giftGifAssetPath(g.giftCode.ifBlank { g.giftEmoji })
                    val resolvedGif = RetrofitClient.resolveUrl(gifPath, tokenManager)
                    showGiftCelebration(
                        gifUrl = resolvedGif,
                        emoji = g.giftEmoji,
                        title = "${g.giftEmoji} ${g.giftName} yuborildi!",
                        subtitle = "Balans: ${res.walletBalanceUzs} so'm"
                    )
                }
                res.stream?.let { syncPvpHud(it) }
            }.onFailure {
                Toast.makeText(this@LiveStreamActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showBuyTicketDialog(info: LiveStreamInfo) {
        val api = RetrofitClient.getApiService(tokenManager)
        androidx.appcompat.app.AlertDialog.Builder(this)
            .setTitle("🎟 Chipta — ${info.ticketPriceUzs} so'm")
            .setMessage("@${info.hostUsername} ning pullik efiriga kirish uchun hamyondan chipta xarid qiling.")
            .setPositiveButton("💳 Chipta olish") { _, _ ->
                lifecycleScope.launch {
                    runCatching {
                        val res = api.buyStreamTicket(request = StreamIdRequest(info.id))
                        Toast.makeText(this@LiveStreamActivity, res.message ?: "Chipta faollashtirildi!", Toast.LENGTH_SHORT).show()
                        joinAsViewer(info.id)
                    }.onFailure {
                        Toast.makeText(this@LiveStreamActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showDonateGoalDialog() {
        val sid = activeStreamId
        if (sid <= 0) return
        val box = android.widget.LinearLayout(this).apply {
            orientation = android.widget.LinearLayout.VERTICAL
            setPadding(40, 16, 40, 8)
        }
        val etAmt = android.widget.EditText(this).apply {
            hint = "Summa (so'm)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
            setText("10000")
        }
        val etMsg = android.widget.EditText(this).apply {
            hint = "Tilak xabari (ixtiyoriy)"
        }
        box.addView(etAmt)
        box.addView(etMsg)
        val api = RetrofitClient.getApiService(tokenManager)
        androidx.appcompat.app.AlertDialog.Builder(this)
            .setTitle("🎯 Efir maqsadiga donat")
            .setView(box)
            .setPositiveButton("💳 Hamyondan") { _, _ ->
                val amt = etAmt.text.toString().toLongOrNull() ?: 10000L
                val msg = etMsg.text.toString().trim()
                lifecycleScope.launch {
                    runCatching {
                        val res = api.donateStream(request = DonateStreamRequest(sid, amt, msg))
                        Toast.makeText(this@LiveStreamActivity, res.message ?: "Donat yuborildi!", Toast.LENGTH_SHORT).show()
                    }.onFailure {
                        Toast.makeText(this@LiveStreamActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    override fun onDestroy() {
        if (activeStreamId > 0) exitLiveStage()
        binding.liveVideoView.release()
        if (secondRendererInited) binding.liveChallengerVideoView.release()
        rtcHelper?.release()
        rtcHelper = null
        super.onDestroy()
    }

    private class StreamListAdapter(
        private val onJoin: (LiveStreamInfo) -> Unit
    ) : RecyclerView.Adapter<StreamListAdapter.Holder>() {

        private var items: List<LiveStreamInfo> = emptyList()

        fun submit(list: List<LiveStreamInfo>) {
            items = list
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
            val b = ItemListCardBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return Holder(b)
        }

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemListCardBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(info: LiveStreamInfo) {
                val isPvp = info.streamMode == "pvp"
                b.tvCardBadge.text = if (isPvp) "⚔️" else "🔴"
                b.tvCardTitle.text = if (isPvp) "PvP: ${info.title}" else info.title
                val opp = if (!info.challengerUsername.isNullOrBlank()) " vs @${info.challengerUsername}" else ""
                b.tvCardSubtitle.text = "@${info.hostUsername}$opp"
                val tkt = if (info.ticketPriceUzs > 0) " • Chipta: ${info.ticketPriceUzs} so'm" else ""
                val goal = if (info.goalTargetUzs > 0) " • Maqsad: ${info.goalPercent}%" else ""
                b.tvCardMeta.text = "${info.viewersCount} tomoshabin$tkt$goal"
                b.root.setOnClickListener { onJoin(info) }
            }
        }
    }
}
