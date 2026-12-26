package uz.socialmvp.app.ui.watch

import android.annotation.SuppressLint
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.media3.common.MediaItem
import androidx.media3.common.PlaybackException
import androidx.media3.common.Player
import androidx.media3.exoplayer.ExoPlayer
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import uz.socialmvp.app.MiloApplication
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.LiveCommentDto
import uz.socialmvp.app.data.model.WatchPartyActionRequest
import uz.socialmvp.app.data.model.WatchPartyCommentRequest
import uz.socialmvp.app.data.model.WatchPartyDto
import uz.socialmvp.app.data.model.WatchPartySyncRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityWatchPartyBinding
import uz.socialmvp.app.databinding.ItemWatchPartyBinding
import java.io.File
import kotlin.math.abs

class WatchPartyActivity : AppCompatActivity() {

    private lateinit var binding: ActivityWatchPartyBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var roomsAdapter: RoomsAdapter
    private lateinit var chatAdapter: WatchChatAdapter

    private var activePartyId: Int = 0
    private var activeParty: WatchPartyDto? = null
    private var lastMsgId: Int = 0
    private val chatMessages = mutableListOf<LiveCommentDto>()
    private var exoPlayer: ExoPlayer? = null
    private var exoHostListener: Player.Listener? = null
    private var activeYouTubeId: String? = null
    @Volatile private var ytCurrentPlaying: Boolean = false
    @Volatile private var ytCurrentSec: Double = 0.0
    @Volatile private var lastHostSyncPlaying: Boolean? = null
    @Volatile private var hostInteractedLocally: Boolean = false
    @Volatile private var suppressExoEvents: Boolean = false
    private var ytWebViewInitialized: Boolean = false

    private var pendingCreateVideoFile: File? = null
    private var pendingCreateVideoMime: String? = null
    private var pendingVideoLabel: TextView? = null

    private val videoPicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null) {
                val mime = contentResolver.getType(uri) ?: "video/mp4"
                val ext = if (mime.contains("webm")) "webm" else "mp4"
                val temp = File(cacheDir, "wp_vid_${System.currentTimeMillis()}.$ext")
                contentResolver.openInputStream(uri)?.use { input ->
                    temp.outputStream().use { out -> input.copyTo(out) }
                }
                if (temp.length() in 1..(40L * 1024 * 1024)) {
                    pendingCreateVideoFile = temp
                    pendingCreateVideoMime = mime
                    pendingVideoLabel?.text = "🎬 Video tanlandi (${temp.length() / 1024} KB)"
                    pendingVideoLabel?.visibility = View.VISIBLE
                } else {
                    temp.delete()
                    Toast.makeText(this, "Video 40 MB dan kichik bo'lishi kerak", Toast.LENGTH_SHORT).show()
                }
            }
        }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityWatchPartyBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        roomsAdapter = RoomsAdapter { room -> enterRoom(room.id) }
        chatAdapter = WatchChatAdapter()

        binding.rvWatchParties.layoutManager = LinearLayoutManager(this)
        binding.rvWatchParties.adapter = roomsAdapter

        binding.rvWatchChat.layoutManager = LinearLayoutManager(this)
        binding.rvWatchChat.adapter = chatAdapter

        binding.swipeWatchRooms.setOnRefreshListener { loadRooms() }
        binding.btnBack.setOnClickListener { handleBackNavigation() }
        binding.btnCreateWatchParty.setOnClickListener { showCreateRoomDialog() }
        binding.btnSyncHostState.setOnClickListener { pushHostSyncState() }
        binding.btnEndWatchParty.setOnClickListener { endCurrentRoom() }
        binding.btnSendWatchMsg.setOnClickListener { sendChatMessage() }

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() = handleBackNavigation()
        })

        loadRooms()
        startRoomPolling()
    }

    private fun handleBackNavigation() {
        if (activePartyId > 0) {
            exitRoom()
        } else {
            finish()
        }
    }

    private fun loadRooms() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getWatchParties()
                roomsAdapter.submitList(res.parties)
                binding.tvWatchEmpty.visibility = if (res.parties.isEmpty()) View.VISIBLE else View.GONE
            }.onFailure { err ->
                Toast.makeText(this@WatchPartyActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
            }
            binding.swipeWatchRooms.isRefreshing = false
        }
    }

    private fun showCreateRoomDialog() {
        pendingCreateVideoFile = null
        pendingCreateVideoMime = null
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 20, 44, 8)
        }
        val etTitle = EditText(this).apply { hint = "Xona nomi (masalan: Kechki kino)" }
        val etUrl = EditText(this).apply { hint = "YouTube havola (youtu.be/...) yoki MP4 havola" }
        val tvPicked = TextView(this).apply {
            textSize = 12f
            setTextColor(ContextCompat.getColor(this@WatchPartyActivity, R.color.brand_primary))
            visibility = View.GONE
            setPadding(0, 8, 0, 4)
        }
        pendingVideoLabel = tvPicked
        val btnPick = Button(this, null, android.R.attr.borderlessButtonStyle).apply {
            text = "🎬 Galereyadan MP4 tanlash"
            isAllCaps = false
            setBackgroundResource(R.drawable.bg_chip_soft)
            setTextColor(ContextCompat.getColor(this@WatchPartyActivity, R.color.brand_primary))
            setOnClickListener {
                (application as? MiloApplication)?.suppressNextLockOnce()
                videoPicker.launch("video/*")
            }
        }
        box.addView(etTitle)
        box.addView(etUrl)
        box.addView(tvPicked)
        box.addView(btnPick)

        AlertDialog.Builder(this)
            .setTitle("📺 Yangi Watch Party ochish")
            .setView(box)
            .setPositiveButton("Yaratish") { _, _ ->
                val title = etTitle.text.toString().trim()
                val url = etUrl.text.toString().trim()
                val vidFile = pendingCreateVideoFile
                if (title.isEmpty() || (url.isEmpty() && vidFile == null)) {
                    Toast.makeText(this, "Sarlavha va video kiriting", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                createRoomOnServer(title, url, vidFile, pendingCreateVideoMime)
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun createRoomOnServer(title: String, url: String, vidFile: File?, mime: String?) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val vidPart = vidFile?.let { f ->
                    MultipartBody.Part.createFormData("video", f.name, f.asRequestBody((mime ?: "video/mp4").toMediaTypeOrNull()))
                }
                val res = api.createWatchParty(
                    subAction = "create".toRequestBody("text/plain".toMediaType()),
                    title = title.toRequestBody("text/plain".toMediaType()),
                    mediaUrl = url.takeIf { it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType()),
                    video = vidPart
                )
                vidFile?.delete()
                if (res.partyId > 0) enterRoom(res.partyId) else loadRooms()
            }.onFailure { err ->
                vidFile?.delete()
                Toast.makeText(this@WatchPartyActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun enterRoom(partyId: Int) {
        activePartyId = partyId
        lastMsgId = 0
        chatMessages.clear()
        chatAdapter.submitList(emptyList())

        binding.watchRoomsPanel.visibility = View.GONE
        binding.watchRoomPanel.visibility = View.VISIBLE
        binding.btnCreateWatchParty.visibility = View.GONE

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getWatchPartyDetail(partyId = partyId, afterId = 0)
                bindPartyRoom(res.party, res.messages, firstLoad = true)
            }.onFailure { err ->
                Toast.makeText(this@WatchPartyActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                exitRoom()
            }
        }
    }

    private fun exitRoom() {
        activePartyId = 0
        activeParty = null
        releasePlayer()
        binding.watchRoomPanel.visibility = View.GONE
        binding.watchRoomsPanel.visibility = View.VISIBLE
        binding.btnCreateWatchParty.visibility = View.VISIBLE
        binding.btnEndWatchParty.visibility = View.GONE
        binding.btnSyncHostState.visibility = View.GONE
        binding.btnOpenYtExternal.visibility = View.GONE
        binding.tvWatchTitle.text = "Watch Party"
        loadRooms()
    }

    private fun extractYouTubeVideoId(rawUrl: String?): String? {
        val s = rawUrl?.trim().orEmpty()
        if (s.isEmpty()) return null
        val uri = runCatching { Uri.parse(s) }.getOrNull()
        val host = uri?.host?.removePrefix("www.")?.lowercase().orEmpty()
        if (host == "youtu.be") {
            val seg = uri?.pathSegments?.firstOrNull().orEmpty()
            if (Regex("^[a-zA-Z0-9_-]{11}$").matches(seg)) return seg
        }
        if (host in setOf("youtube.com", "m.youtube.com", "music.youtube.com")) {
            val v = uri?.getQueryParameter("v").orEmpty()
            if (Regex("^[a-zA-Z0-9_-]{11}$").matches(v)) return v
            val segs = uri?.pathSegments.orEmpty()
            if (segs.size >= 2 && segs[0] in setOf("shorts", "live", "embed", "v")) {
                if (Regex("^[a-zA-Z0-9_-]{11}$").matches(segs[1])) return segs[1]
            }
        }
        val m = Regex("(?:youtube\\.com/(?:watch\\?.*v=|shorts/|live/|embed/)|youtu\\.be/)([a-zA-Z0-9_-]{11})").find(s)
        return m?.groupValues?.getOrNull(1)
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun loadYouTubeIntoWebView(
        ytId: String,
        isHost: Boolean,
        initialPlaying: Boolean,
        initialTimeSec: Double
    ) {
        val wv = binding.watchYtWebView
        if (!ytWebViewInitialized) {
            ytWebViewInitialized = true
            wv.settings.apply {
                javaScriptEnabled = true
                domStorageEnabled = true
                mediaPlaybackRequiresUserGesture = false
                mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
                javaScriptCanOpenWindowsAutomatically = true
                setSupportMultipleWindows(false)
                loadWithOverviewMode = true
                useWideViewPort = true
            }
            wv.webChromeClient = WebChromeClient()
            wv.webViewClient = WebViewClient()
            wv.addJavascriptInterface(AndroidYtBridge(), "MiloYtAndroid")
        }
        wv.onResume()
        val parsedBase = runCatching { Uri.parse(RetrofitClient.getBaseUrl(tokenManager)) }.getOrNull()
        val embedOrigin = if (parsedBase?.scheme.equals("https", ignoreCase = true) && !parsedBase?.host.isNullOrBlank()) {
            "https://${parsedBase!!.host}"
        } else {
            "https://fastpayy.uz"
        }
        val autoFlag = if (initialPlaying) 1 else 0
        val startSec = initialTimeSec.toInt().coerceAtLeast(0)
        val hostFlag = if (isHost) "true" else "false"
        val html = """
            <!DOCTYPE html>
            <html><head>
            <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
            <style>
              html,body,#player{margin:0;padding:0;width:100%;height:100%;background:#000;overflow:hidden;position:relative;}
              #unmuteBtn{display:none;position:fixed;top:10px;right:10px;z-index:99;background:rgba(15,23,42,.88);color:#fff;border:1px solid rgba(255,255,255,.28);border-radius:999px;padding:7px 13px;font:600 12px/1 sans-serif;cursor:pointer;}
            </style>
            </head><body>
            <div id="player"></div>
            <button id="unmuteBtn" type="button" onclick="if(window.miloUnmute)window.miloUnmute();">🔊 Ovozni yoqish</button>
            <script src="https://www.youtube.com/iframe_api"></script>
            <script>
              var ytP=null,ytRdy=false,suppressSync=false,isHost=$hostFlag,userUnmuted=false,pendingSync=null;
              function showUnmute(){
                var b=document.getElementById('unmuteBtn');
                if(b&&!userUnmuted)b.style.display='block';
              }
              window.miloUnmute=function(){
                userUnmuted=true;
                var b=document.getElementById('unmuteBtn');
                if(b)b.style.display='none';
                if(ytP){try{ytP.unMute();ytP.setVolume(100);}catch(_){}}
              };
              function onYouTubeIframeAPIReady(){
                ytP=new YT.Player('player',{
                  videoId:'$ytId',
                  playerVars:{playsinline:1,rel:0,modestbranding:1,controls:1,autoplay:$autoFlag,start:$startSec,origin:'$embedOrigin'},
                  events:{
                    onReady:function(e){
                      ytRdy=true;
                      if(pendingSync){
                        var ps=pendingSync;pendingSync=null;
                        window.miloYtSync(ps.playing,ps.sec);
                        return;
                      }
                      if($autoFlag===1){
                        suppressSync=true;
                        try{
                          if(!userUnmuted){e.target.mute();showUnmute();}
                          e.target.playVideo();
                          if($startSec>1){e.target.seekTo($startSec,true);}
                        }catch(_){}
                        finally{setTimeout(function(){suppressSync=false;},600);}
                      }
                    },
                    onError:function(ev){
                      try{MiloYtAndroid.onYtError(ev&&ev.data?Number(ev.data):0);}catch(_){}
                    },
                    onStateChange:function(e){
                      if(ytP&&typeof ytP.isMuted==='function'&&!ytP.isMuted()){
                        userUnmuted=true;
                        var b=document.getElementById('unmuteBtn');
                        if(b)b.style.display='none';
                      }
                      if(suppressSync||!ytRdy)return;
                      var pl=(e.data===YT.PlayerState.PLAYING);
                      var tm=ytP.getCurrentTime?ytP.getCurrentTime():0;
                      if(e.data===YT.PlayerState.PLAYING||e.data===YT.PlayerState.PAUSED){
                        MiloYtAndroid.onYtState(pl,tm);
                      }
                    }
                  }
                });
              }
              window.miloYtSync=function(playing,sec){
                if(!ytRdy||!ytP){pendingSync={playing:playing,sec:sec};return;}
                suppressSync=true;
                try{
                  var cur=ytP.getCurrentTime?ytP.getCurrentTime():0;
                  var st=ytP.getPlayerState?ytP.getPlayerState():-1;
                  if(playing&&st!==YT.PlayerState.PLAYING&&st!==YT.PlayerState.BUFFERING&&ytP.playVideo){
                    if(!userUnmuted&&ytP.mute){try{ytP.mute();showUnmute();}catch(_){}}
                    ytP.playVideo();
                  }
                  if(Math.abs(cur-sec)>2.6&&ytP.seekTo)ytP.seekTo(sec,true);
                  if(!playing&&(st===YT.PlayerState.PLAYING||st===YT.PlayerState.BUFFERING)&&ytP.pauseVideo){
                    ytP.pauseVideo();
                  }
                }finally{setTimeout(function(){suppressSync=false;},550);}
              };
              window.miloYtGetState=function(){
                if(!ytRdy||!ytP)return "0|0";
                var pl=(ytP.getPlayerState&&ytP.getPlayerState()===YT.PlayerState.PLAYING)?1:0;
                var tm=ytP.getCurrentTime?ytP.getCurrentTime():0;
                return pl+"|"+tm;
              };
            </script></body></html>
        """.trimIndent()
        wv.loadDataWithBaseURL(embedOrigin, html, "text/html", "utf-8", null)
    }

    private inner class AndroidYtBridge {
        @JavascriptInterface
        fun onYtState(playing: Boolean, currentSec: Double) {
            ytCurrentPlaying = playing
            ytCurrentSec = currentSec
            runOnUiThread {
                if (activeParty?.isHost == true && activeYouTubeId != null) {
                    hostInteractedLocally = true
                    sendSyncPayload(playing, currentSec, showToast = false)
                }
            }
        }

        @JavascriptInterface
        fun onYtError(code: Int) {
            runOnUiThread {
                val msg = if (code == 101 || code == 150 || code == 153) {
                    "YouTube egasi tashqi ijroni cheklagan (kod $code) — YouTube tugmasidan oching"
                } else {
                    "YouTube pleer xatosi (kod: $code)"
                }
                Toast.makeText(this@WatchPartyActivity, msg, Toast.LENGTH_LONG).show()
            }
        }
    }

    private fun bindPartyRoom(party: WatchPartyDto, newMsgs: List<LiveCommentDto>, firstLoad: Boolean) {
        activeParty = party
        if (party.status == "ended") {
            Toast.makeText(this, "Watch Party yakunlandi", Toast.LENGTH_SHORT).show()
            exitRoom()
            return
        }

        val ytId = extractYouTubeVideoId(party.mediaUrl)
        binding.tvWatchTitle.text = party.title
        binding.btnSyncHostState.visibility = if (party.isHost) View.VISIBLE else View.GONE
        binding.btnEndWatchParty.visibility = if (party.isHost) View.VISIBLE else View.GONE
        if (ytId != null) {
            binding.btnOpenYtExternal.visibility = View.VISIBLE
            binding.btnOpenYtExternal.setOnClickListener {
                runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(party.mediaUrl))) }
            }
        } else {
            binding.btnOpenYtExternal.visibility = View.GONE
        }

        val canFollowRemote = !party.isHost || !hostInteractedLocally
        binding.tvWatchSyncStatus.text = if (party.isHost && hostInteractedLocally) {
            "👑 Mezbon (@${party.hostUsername}) • Boshqaruvingiz barchaga sinxronlanadi"
        } else {
            val st = if (party.isPlaying) "▶ Ijro etilmoqda" else "⏸ Pauza"
            "$st • Mezbon: @${party.hostUsername}"
        }

        if (ytId != null) {
            if (firstLoad || activeYouTubeId != ytId) {
                releasePlayer(resetWebView = false)
                activeYouTubeId = ytId
                binding.watchPlayerView.visibility = View.GONE
                binding.watchYtWebView.visibility = View.VISIBLE
                loadYouTubeIntoWebView(ytId, party.isHost, party.isPlaying, party.playbackTime)
            } else if (canFollowRemote) {
                binding.watchYtWebView.evaluateJavascript(
                    "if(window.miloYtSync) window.miloYtSync(${party.isPlaying}, ${party.playbackTime});",
                    null
                )
            }
        } else {
            val mediaUrl = RetrofitClient.resolveUrl(party.mediaUrl, tokenManager)
            if ((firstLoad || exoPlayer == null) && mediaUrl.isNotEmpty()) {
                releasePlayer()
                binding.watchYtWebView.visibility = View.GONE
                binding.watchPlayerView.visibility = View.VISIBLE
                lastHostSyncPlaying = party.isPlaying
                val player = ExoPlayer.Builder(this).build().apply {
                    suppressExoEvents = true
                    setMediaItem(MediaItem.fromUri(Uri.parse(mediaUrl)))
                    prepare()
                    if (party.playbackTime > 0.5) {
                        seekTo((party.playbackTime * 1000).toLong())
                    }
                    playWhenReady = party.isPlaying
                    suppressExoEvents = false
                }
                val listener = object : Player.Listener {
                    override fun onPlayWhenReadyChanged(playWhenReady: Boolean, reason: Int) {
                        if (suppressExoEvents) return
                        if (activeParty?.isHost == true && activeYouTubeId == null) {
                            hostInteractedLocally = true
                            lastHostSyncPlaying = playWhenReady
                            sendSyncPayload(
                                playWhenReady,
                                (exoPlayer?.currentPosition ?: 0L) / 1000.0,
                                showToast = false
                            )
                        }
                    }

                    override fun onIsPlayingChanged(isPlaying: Boolean) {
                        if (suppressExoEvents) return
                        if (activeParty?.isHost == true && activeYouTubeId == null && isPlaying) {
                            // Refresh timestamp once buffering transitions to active frame playback
                            if (exoPlayer?.playWhenReady == true && hostInteractedLocally) {
                                lastHostSyncPlaying = true
                                sendSyncPayload(
                                    true,
                                    (exoPlayer?.currentPosition ?: 0L) / 1000.0,
                                    showToast = false
                                )
                            }
                        }
                    }

                    override fun onPositionDiscontinuity(
                        oldPosition: Player.PositionInfo,
                        newPosition: Player.PositionInfo,
                        reason: Int
                    ) {
                        if (suppressExoEvents) return
                        if (activeParty?.isHost == true && activeYouTubeId == null &&
                            reason == Player.DISCONTINUITY_REASON_SEEK
                        ) {
                            hostInteractedLocally = true
                            val playingNow = exoPlayer?.playWhenReady == true
                            lastHostSyncPlaying = playingNow
                            sendSyncPayload(playingNow, newPosition.positionMs / 1000.0, showToast = false)
                        }
                    }

                    override fun onPlayerError(error: PlaybackException) {
                        Toast.makeText(
                            this@WatchPartyActivity,
                            "Video yuklanmadi: ${error.errorCodeName}",
                            Toast.LENGTH_LONG
                        ).show()
                    }
                }
                exoHostListener = listener
                player.addListener(listener)
                exoPlayer = player
                binding.watchPlayerView.player = player
            } else if (canFollowRemote) {
                exoPlayer?.let { p ->
                    val targetMs = (party.playbackTime * 1000).toLong()
                    suppressExoEvents = true
                    try {
                        if (party.isPlaying && p.playbackState == Player.STATE_IDLE) {
                            p.prepare()
                        }
                        if (abs(p.currentPosition - targetMs) > 2500L) {
                            p.seekTo(targetMs)
                        }
                        if (p.playWhenReady != party.isPlaying) {
                            p.playWhenReady = party.isPlaying
                        }
                    } finally {
                        suppressExoEvents = false
                    }
                }
            }
        }

        if (newMsgs.isNotEmpty()) {
            newMsgs.forEach { m -> if (chatMessages.none { it.id == m.id }) chatMessages.add(m) }
            lastMsgId = chatMessages.maxOfOrNull { it.id } ?: lastMsgId
            chatAdapter.submitList(chatMessages.toList())
            binding.rvWatchChat.scrollToPosition(chatMessages.size - 1)
        }
    }

    private fun pushHostSyncState() {
        val party = activeParty ?: return
        if (!party.isHost) return
        hostInteractedLocally = true
        if (activeYouTubeId != null) {
            binding.watchYtWebView.evaluateJavascript(
                "window.miloYtGetState ? window.miloYtGetState() : '0|0'"
            ) { raw ->
                val clean = raw?.trim()?.removeSurrounding("\"") ?: ""
                val parts = clean.split("|")
                val playing = (parts.getOrNull(0) == "1")
                val sec = parts.getOrNull(1)?.toDoubleOrNull() ?: ytCurrentSec
                sendSyncPayload(playing, sec, showToast = true)
            }
            return
        }
        val p = exoPlayer ?: return
        sendSyncPayload(p.playWhenReady, p.currentPosition / 1000.0, showToast = true)
    }

    private fun sendSyncPayload(isPlaying: Boolean, playbackTime: Double, showToast: Boolean) {
        val party = activeParty ?: return
        if (!party.isHost) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                api.syncWatchParty(
                    request = WatchPartySyncRequest(
                        partyId = party.id,
                        isPlaying = isPlaying,
                        playbackTime = playbackTime
                    )
                )
                if (showToast) {
                    Toast.makeText(this@WatchPartyActivity, "Sinxronlandi!", Toast.LENGTH_SHORT).show()
                }
            }.onFailure { err ->
                lastHostSyncPlaying = null
                if (showToast) {
                    Toast.makeText(this@WatchPartyActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun sendChatMessage() {
        val sid = activePartyId
        val txt = binding.etWatchMsg.text?.toString()?.trim().orEmpty()
        if (sid <= 0 || txt.isEmpty()) return
        val api = RetrofitClient.getApiService(tokenManager)
        binding.btnSendWatchMsg.isEnabled = false
        lifecycleScope.launch {
            runCatching {
                api.commentWatchParty(request = WatchPartyCommentRequest(partyId = sid, content = txt))
                binding.etWatchMsg.text?.clear()
                val res = api.getWatchPartyDetail(partyId = sid, afterId = lastMsgId)
                bindPartyRoom(res.party, res.messages, firstLoad = false)
            }.onFailure { err ->
                Toast.makeText(this@WatchPartyActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
            }
            binding.btnSendWatchMsg.isEnabled = true
        }
    }

    private fun endCurrentRoom() {
        val sid = activePartyId
        if (sid <= 0) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                api.watchPartyAction(request = WatchPartyActionRequest("end", sid))
                exitRoom()
            }
        }
    }

    private fun startRoomPolling() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                while (isActive) {
                    delay(1800)
                    val sid = activePartyId
                    if (sid > 0) {
                        val currentDto = activeParty
                        if (currentDto?.isHost == true && hostInteractedLocally) {
                            if (activeYouTubeId == null) {
                                val p = exoPlayer
                                if (p != null) {
                                    val sec = p.currentPosition / 1000.0
                                    val intendedPlaying = p.playWhenReady
                                    if (intendedPlaying != currentDto.isPlaying ||
                                        (intendedPlaying && abs(sec - currentDto.playbackTime) > 3.0)
                                    ) {
                                        lastHostSyncPlaying = intendedPlaying
                                        sendSyncPayload(intendedPlaying, sec, showToast = false)
                                    }
                                }
                            } else {
                                binding.watchYtWebView.evaluateJavascript(
                                    "window.miloYtGetState ? window.miloYtGetState() : '0|0'"
                                ) { raw ->
                                    val clean = raw?.trim()?.removeSurrounding("\"") ?: ""
                                    val parts = clean.split("|")
                                    val playing = (parts.getOrNull(0) == "1")
                                    val sec = parts.getOrNull(1)?.toDoubleOrNull() ?: ytCurrentSec
                                    val dtoNow = activeParty
                                    if (dtoNow?.isHost == true && hostInteractedLocally &&
                                        (playing != dtoNow.isPlaying || (playing && abs(sec - dtoNow.playbackTime) > 3.0))
                                    ) {
                                        ytCurrentPlaying = playing
                                        ytCurrentSec = sec
                                        sendSyncPayload(playing, sec, showToast = false)
                                    }
                                }
                            }
                        }
                        runCatching {
                            val res = api.getWatchPartyDetail(partyId = sid, afterId = lastMsgId)
                            bindPartyRoom(res.party, res.messages, firstLoad = false)
                        }
                    }
                }
            }
        }
    }

    private fun releasePlayer(resetWebView: Boolean = true) {
        runCatching {
            exoHostListener?.let { exoPlayer?.removeListener(it) }
            binding.watchPlayerView.player = null
            exoPlayer?.release()
        }
        exoHostListener = null
        lastHostSyncPlaying = null
        hostInteractedLocally = false
        suppressExoEvents = false
        exoPlayer = null
        activeYouTubeId = null
        if (resetWebView && ytWebViewInitialized) {
            runCatching {
                binding.watchYtWebView.loadUrl("about:blank")
                binding.watchYtWebView.onPause()
            }
        }
        binding.watchYtWebView.visibility = View.GONE
        binding.watchPlayerView.visibility = View.VISIBLE
    }

    override fun onResume() {
        super.onResume()
        if (ytWebViewInitialized && activeYouTubeId != null) {
            runCatching { binding.watchYtWebView.onResume() }
        }
    }

    override fun onPause() {
        exoPlayer?.pause()
        if (ytWebViewInitialized) {
            runCatching {
                binding.watchYtWebView.evaluateJavascript(
                    "if(typeof ytP!=='undefined'&&ytP&&ytP.pauseVideo) ytP.pauseVideo();",
                    null
                )
                binding.watchYtWebView.onPause()
            }
        }
        super.onPause()
    }

    override fun onDestroy() {
        releasePlayer()
        if (ytWebViewInitialized) {
            runCatching { binding.watchYtWebView.destroy() }
        }
        super.onDestroy()
    }

    private class RoomsAdapter(
        private val onJoin: (WatchPartyDto) -> Unit
    ) : RecyclerView.Adapter<RoomsAdapter.VH>() {

        private var items: List<WatchPartyDto> = emptyList()
        fun submitList(list: List<WatchPartyDto>) {
            items = list
            notifyDataSetChanged()
        }

        class VH(val binding: ItemWatchPartyBinding) : RecyclerView.ViewHolder(binding.root)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): VH =
            VH(ItemWatchPartyBinding.inflate(LayoutInflater.from(parent.context), parent, false))

        override fun getItemCount(): Int = items.size

        override fun onBindViewHolder(holder: VH, position: Int) {
            val item = items[position]
            val b = holder.binding
            val ytBadge = if (item.mediaUrl.contains("youtu", ignoreCase = true)) "▶ YouTube • " else ""
            b.tvWpTitle.text = "$ytBadge${item.title}"
            b.tvWpHost.text = "Mezbon: @${item.hostUsername}"
            b.tvWpStatus.text = if (item.isPlaying) "▶ Hozir efirda" else "⏸ Kutish holatida"
            b.btnJoinWp.setOnClickListener { onJoin(item) }
            b.root.setOnClickListener { onJoin(item) }
        }
    }

    private class WatchChatAdapter : RecyclerView.Adapter<WatchChatAdapter.VH>() {
        private var items: List<LiveCommentDto> = emptyList()
        fun submitList(list: List<LiveCommentDto>) {
            items = list
            notifyDataSetChanged()
        }

        class VH(val tv: TextView) : RecyclerView.ViewHolder(tv)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): VH {
            val tv = TextView(parent.context).apply {
                textSize = 13.5f
                setPadding(6, 6, 6, 6)
                setTextColor(ContextCompat.getColor(parent.context, R.color.text_primary))
            }
            return VH(tv)
        }

        override fun getItemCount(): Int = items.size

        override fun onBindViewHolder(holder: VH, position: Int) {
            val c = items[position]
            holder.tv.text = "@${c.username}: ${c.content}"
        }
    }
}
