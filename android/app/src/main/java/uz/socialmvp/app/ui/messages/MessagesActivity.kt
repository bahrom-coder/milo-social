package uz.socialmvp.app.ui.messages

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.media.MediaPlayer
import android.media.MediaRecorder
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.OpenableColumns
import android.text.Editable
import android.text.TextWatcher
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import coil.load
import com.google.gson.Gson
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
import uz.socialmvp.app.data.local.OfflineStore
import uz.socialmvp.app.data.local.PendingMessageExtra
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.ChatGameMoveRequest
import uz.socialmvp.app.data.model.ChatGameStartRequest
import uz.socialmvp.app.data.model.ChatPartner
import uz.socialmvp.app.data.model.ConversationItem
import uz.socialmvp.app.data.model.DeleteMessageRequest
import uz.socialmvp.app.data.model.DirectMessage
import uz.socialmvp.app.data.model.EditMessageRequest
import uz.socialmvp.app.data.model.ForwardMessageRequest
import uz.socialmvp.app.data.model.MuteConversationRequest
import uz.socialmvp.app.data.model.ReactMessageRequest
import uz.socialmvp.app.data.model.TranslateRequest
import uz.socialmvp.app.data.model.TypingRequest
import uz.socialmvp.app.data.model.ViewOnceOpenRequest
import uz.socialmvp.app.data.model.WalletTransferRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityMessagesBinding
import uz.socialmvp.app.databinding.ItemConversationBinding
import uz.socialmvp.app.databinding.ItemMessageBinding
import uz.socialmvp.app.ui.common.GlobalAudioManager
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.bounceTap
import uz.socialmvp.app.ui.common.showFullscreenImageViewer
import uz.socialmvp.app.ui.common.showFullscreenVideoPlayer
import uz.socialmvp.app.ui.common.showGiftCelebration
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.ui.profile.ProfileActivity
import uz.socialmvp.app.ui.rtc.CallActivity
import uz.socialmvp.app.ui.shop.ShopStyleHelper
import java.io.File
import java.io.IOException

class MessagesActivity : AppCompatActivity() {

    private lateinit var binding: ActivityMessagesBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var offlineStore: OfflineStore
    private val offlineGson = Gson()

    private var partnerId: Int = 0
    private var cachedConversations: List<ConversationItem> = emptyList()
    private var lastMessageId: Int = 0
    private var lastTypingSentMs: Long = 0L
    private var mediaRecorder: MediaRecorder? = null
    private var recordingFile: File? = null
    private var isRecording = false
    private var mediaPlayer: MediaPlayer? = null
    private var replyToMsg: DirectMessage? = null
    private var selectedTtlSeconds: Int = 0
    private var nextMediaViewOnce: Boolean = false
    private var searchQuery: String = ""
    private var activePartnerObj: ChatPartner? = null
    private var pendingVideoCaptureFile: File? = null
    private val messages = mutableListOf<DirectMessage>()
    private lateinit var msgAdapter: MessageAdapter
    private lateinit var convAdapter: ConversationAdapter

    private val audioPermLauncher =
        registerForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
            if (granted) startVoiceRecording()
            else Toast.makeText(this, "Ovozli xabar uchun mikrofon ruxsati kerak", Toast.LENGTH_SHORT).show()
        }

    private val cameraPermLauncher =
        registerForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
            if (granted) launchCameraVideoNote()
            else Toast.makeText(this, "Video doira yozish uchun kamera ruxsati kerak", Toast.LENGTH_SHORT).show()
        }

    private val chatImagePicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null && partnerId > 0) sendImageMessage(uri)
        }

    private val videoNotePicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null && partnerId > 0) sendVideoNoteFromUri(uri)
        }

    private val captureVideoNoteLauncher =
        registerForActivityResult(ActivityResultContracts.CaptureVideo()) { saved ->
            val file = pendingVideoCaptureFile
            pendingVideoCaptureFile = null
            if (saved && file != null && file.exists() && file.length() > 0 && partnerId > 0) {
                uploadVideoNoteFile(file, "video/mp4")
            } else {
                file?.delete()
            }
        }

    private val docPicker =
        registerForActivityResult(ActivityResultContracts.OpenDocument()) { uri: Uri? ->
            if (uri != null && partnerId > 0) sendDocumentFromUri(uri)
        }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityMessagesBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        offlineStore = OfflineStore(this)
        partnerId = intent.getIntExtra(EXTRA_USER_ID, 0)

        binding.btnBack.setOnClickListener {
            if (partnerId > 0 && intent.getIntExtra(EXTRA_USER_ID, 0) == 0) {
                partnerId = 0
                showConversationsMode()
            } else {
                finish()
            }
        }

        convAdapter = ConversationAdapter { conv ->
            partnerId = conv.partnerId
            openThread(partnerId)
        }
        msgAdapter = MessageAdapter(
            currentUserId = tokenManager.getUserId(),
            onPlayAudio = { path -> playAudioUrl(RetrofitClient.resolveUrl(path, tokenManager)) },
            onLongClickMessage = { msg -> showMessageOptions(msg) },
            onOpenViewOnce = { msg -> openViewOnceMedia(msg) },
            onGameMove = { msg, cell, rpsMove -> playChatGameMove(msg, cell, rpsMove) }
        )

        binding.recyclerChat.layoutManager = LinearLayoutManager(this)

        binding.tvChatReplyBanner.setOnClickListener { setReplyTarget(null) }
        binding.tvChatTitle.setOnClickListener {
            if (partnerId > 0) showPartnerMediaAndProfileSheet()
        }
        binding.btnNewChat.setOnClickListener { showNewChatUserPicker() }
        binding.btnChatSearch.setOnClickListener { toggleChatSearchBar() }
        binding.btnCloseChatSearch.setOnClickListener {
            searchQuery = ""
            binding.etChatSearch.text?.clear()
            binding.chatSearchBar.visibility = View.GONE
            applyThreadListToAdapter()
        }
        binding.etChatSearch.addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(s: CharSequence?, start: Int, count: Int, after: Int) {}
            override fun onTextChanged(s: CharSequence?, start: Int, before: Int, count: Int) {
                searchQuery = s?.toString()?.trim().orEmpty()
                applyThreadListToAdapter()
            }
            override fun afterTextChanged(s: Editable?) {}
        })
        binding.btnMsgAttach.setOnClickListener { showAttachChooserSheet() }
        binding.btnMsgSticker.setOnClickListener { showStickerPicker() }
        binding.btnMsgTtl.setOnClickListener { showTtlPicker() }
        binding.btnSendMessage.setOnClickListener {
            it.bounceTap()
            sendMessage()
        }
        binding.btnRecordVoice.setOnClickListener { toggleVoiceRecord() }
        binding.etMessage.addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(s: CharSequence?, start: Int, count: Int, after: Int) {}
            override fun onTextChanged(s: CharSequence?, start: Int, before: Int, count: Int) {
                val now = System.currentTimeMillis()
                if (partnerId > 0 && now - lastTypingSentMs >= 2500L) {
                    lastTypingSentMs = now
                    val api = RetrofitClient.getApiService(tokenManager)
                    lifecycleScope.launch { runCatching { api.setTyping(request = TypingRequest(partnerId)) } }
                }
            }
            override fun afterTextChanged(s: Editable?) {}
        })

        if (partnerId > 0) {
            openThread(partnerId)
        } else {
            showConversationsMode()
        }

        startPolling()
    }

    private fun setReplyTarget(msg: DirectMessage?) {
        replyToMsg = msg
        if (msg == null) {
            binding.tvChatReplyBanner.visibility = View.GONE
        } else {
            val snippet = (if (msg.isDeleted) "Xabar o'chirildi" else msg.content).ifBlank { "[Media]" }.take(70)
            binding.tvChatReplyBanner.text = "↩ Javob: $snippet   ✕"
            binding.tvChatReplyBanner.visibility = View.VISIBLE
        }
    }

    private fun showConversationsMode() {
        setReplyTarget(null)
        activePartnerObj = null
        searchQuery = ""
        binding.chatSearchBar.visibility = View.GONE
        binding.etChatSearch.text?.clear()
        binding.tvChatTitle.text = "Suhbatlar"
        binding.tvChatStatus.visibility = View.GONE
        binding.chatInputBar.visibility = View.GONE
        binding.btnNewChat.visibility = View.VISIBLE
        binding.btnChatSearch.visibility = View.GONE
        binding.btnChatTransfer.visibility = View.GONE
        binding.btnChatMute.visibility = View.GONE
        binding.btnChatAudioCall.visibility = View.GONE
        binding.btnChatVideoCall.visibility = View.GONE
        binding.recyclerChat.adapter = convAdapter
        loadConversations()
    }

    private fun loadConversations() {
        val cached = offlineStore.loadConversations()
        if (cached.isNotEmpty()) {
            convAdapter.submit(cached)
            binding.tvChatEmpty.visibility = View.GONE
        }
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.getConversations()
                cachedConversations = res.conversations
                offlineStore.saveConversations(res.conversations)
                convAdapter.submit(res.conversations)
                binding.tvChatStatus.visibility = View.GONE
                binding.tvChatEmpty.text = "Hozircha suhbatlar yo'q\nYangi chat boshlash uchun + tugmasini bosing"
                binding.tvChatEmpty.visibility = if (res.conversations.isEmpty() && partnerId == 0) View.VISIBLE else View.GONE
            } catch (e: Exception) {
                if (e is IOException && cached.isNotEmpty()) {
                    binding.tvChatStatus.text = "📡 Oflayn kesh"
                    binding.tvChatStatus.visibility = View.VISIBLE
                } else {
                    Toast.makeText(this@MessagesActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun openThread(targetId: Int) {
        setReplyTarget(null)
        searchQuery = ""
        binding.chatSearchBar.visibility = View.GONE
        binding.etChatSearch.text?.clear()
        binding.btnNewChat.visibility = View.GONE
        binding.btnChatSearch.visibility = View.VISIBLE
        binding.chatInputBar.visibility = View.VISIBLE
        binding.tvChatEmpty.visibility = View.GONE
        binding.recyclerChat.adapter = msgAdapter
        messages.clear()
        lastMessageId = 0

        val cachedMsgs = offlineStore.loadThread(targetId)
        val queuedLocal = offlineStore.getPendingItems(OfflineStore.KIND_MESSAGE, targetId)
            .map { q -> buildQueuedMessage(q.id, targetId, q.content) }
        if (cachedMsgs.isNotEmpty() || queuedLocal.isNotEmpty()) {
            messages.addAll(cachedMsgs)
            messages.addAll(queuedLocal)
            lastMessageId = cachedMsgs.maxOfOrNull { it.id } ?: 0
            applyThreadListToAdapter()
            binding.recyclerChat.scrollToPosition((messages.size - 1).coerceAtLeast(0))
        }

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.getChatThread(targetId, 0)
                activePartnerObj = res.partner
                offlineStore.saveThread(targetId, res.messages)
                binding.tvChatTitle.text = "@${res.partner.username}"
                updatePartnerStatus(res.partner)
                binding.btnChatTransfer.visibility = View.VISIBLE
                binding.btnChatMute.visibility = View.VISIBLE
                var isMutedNow = res.partner.isMuted
                binding.btnChatMute.text = if (isMutedNow) "🔇" else "🔔"
                binding.btnChatMute.setOnClickListener {
                    lifecycleScope.launch {
                        runCatching {
                            api.muteConversation(request = MuteConversationRequest(targetId))
                        }.onSuccess { mr ->
                            isMutedNow = mr.isMuted
                            binding.btnChatMute.text = if (isMutedNow) "🔇" else "🔔"
                            Toast.makeText(this@MessagesActivity, mr.message ?: "Yangilandi", Toast.LENGTH_SHORT).show()
                        }.onFailure { err ->
                            Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                        }
                    }
                }
                binding.btnChatTransfer.setOnClickListener {
                    showChatTransferDialog(res.partner.username)
                }
                binding.btnChatAudioCall.visibility = View.VISIBLE
                binding.btnChatVideoCall.visibility = View.VISIBLE
                binding.btnChatAudioCall.setOnClickListener {
                    startActivity(
                        Intent(this@MessagesActivity, CallActivity::class.java)
                            .putExtra(CallActivity.EXTRA_ROLE, "caller")
                            .putExtra(CallActivity.EXTRA_CALL_TYPE, "audio")
                            .putExtra(CallActivity.EXTRA_USER_ID, targetId)
                            .putExtra(CallActivity.EXTRA_PEER_NAME, res.partner.username)
                    )
                }
                binding.btnChatVideoCall.setOnClickListener {
                    startActivity(
                        Intent(this@MessagesActivity, CallActivity::class.java)
                            .putExtra(CallActivity.EXTRA_ROLE, "caller")
                            .putExtra(CallActivity.EXTRA_CALL_TYPE, "video")
                            .putExtra(CallActivity.EXTRA_USER_ID, targetId)
                            .putExtra(CallActivity.EXTRA_PEER_NAME, res.partner.username)
                    )
                }
                val stillQueued = offlineStore.getPendingItems(OfflineStore.KIND_MESSAGE, targetId)
                    .map { q -> buildQueuedMessage(q.id, targetId, q.content) }
                messages.clear()
                messages.addAll(res.messages)
                messages.addAll(stillQueued)
                lastMessageId = res.messages.lastOrNull()?.id ?: 0
                applyThreadListToAdapter()
                if (messages.isEmpty()) {
                    binding.tvChatEmpty.text = "Suhbatni birinchi xabardan boshlang!"
                    binding.tvChatEmpty.visibility = View.VISIBLE
                } else {
                    binding.tvChatEmpty.visibility = View.GONE
                    binding.recyclerChat.scrollToPosition(messages.size - 1)
                }
                flushPendingMessages(targetId)
            } catch (e: Exception) {
                if (e is IOException) {
                    binding.tvChatStatus.text = "📡 Oflayn kesh"
                    binding.tvChatStatus.visibility = View.VISIBLE
                } else {
                    Toast.makeText(this@MessagesActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun buildQueuedMessage(queueId: Long, receiverId: Int, text: String): DirectMessage {
        return DirectMessage(
            id = -(queueId.toInt().coerceAtLeast(1)),
            senderId = tokenManager.getUserId(),
            receiverId = receiverId,
            content = text,
            isMine = true,
            createdAt = "🕒 Navbatda"
        )
    }

    private suspend fun flushPendingMessages(targetPeerId: Int) {
        val pending = offlineStore.getPendingItems(OfflineStore.KIND_MESSAGE, targetPeerId)
        if (pending.isEmpty()) return
        val api = RetrofitClient.getApiService(tokenManager)
        var changed = false
        for (q in pending) {
            try {
                val extra = runCatching {
                    offlineGson.fromJson(q.extraJson, PendingMessageExtra::class.java)
                }.getOrNull()
                val res = api.sendMessage(
                    receiverId = targetPeerId.toString().toRequestBody("text/plain".toMediaType()),
                    content = q.content.toRequestBody("text/plain".toMediaType()),
                    replyToId = extra?.replyToId?.toString()?.toRequestBody("text/plain".toMediaType()),
                    ttlSeconds = null
                )
                offlineStore.deletePendingItem(q.id)
                val tempId = -(q.id.toInt().coerceAtLeast(1))
                messages.removeAll { it.id == tempId }
                if (messages.none { it.id == res.message.id }) {
                    messages.add(res.message)
                }
                lastMessageId = maxOf(lastMessageId, res.message.id)
                changed = true
            } catch (e: Exception) {
                if (e is IOException) break
                offlineStore.deletePendingItem(q.id)
                messages.removeAll { it.id == -(q.id.toInt().coerceAtLeast(1)) }
                changed = true
            }
        }
        if (changed) {
            offlineStore.saveThread(targetPeerId, messages.filter { it.id > 0 })
            binding.tvChatEmpty.visibility = if (messages.isEmpty()) View.VISIBLE else View.GONE
            msgAdapter.submit(messages.toList())
            if (messages.isNotEmpty()) {
                binding.recyclerChat.scrollToPosition(messages.size - 1)
            }
        }
    }

    private fun sendMessage() {
        val text = binding.etMessage.text?.toString()?.trim().orEmpty()
        if (text.isEmpty() || partnerId <= 0) return

        val replyIdSnapshot = replyToMsg?.id
        val replyPart = replyIdSnapshot?.toString()?.toRequestBody("text/plain".toMediaType())
        val ttlPart = if (selectedTtlSeconds > 0) selectedTtlSeconds.toString().toRequestBody("text/plain".toMediaType()) else null
        binding.btnSendMessage.isEnabled = false
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.sendMessage(
                    receiverId = partnerId.toString().toRequestBody("text/plain".toMediaType()),
                    content = text.toRequestBody("text/plain".toMediaType()),
                    replyToId = replyPart,
                    ttlSeconds = ttlPart
                )
                binding.etMessage.text?.clear()
                setReplyTarget(null)
                messages.add(res.message)
                lastMessageId = maxOf(lastMessageId, res.message.id)
                offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                binding.tvChatEmpty.visibility = View.GONE
                msgAdapter.submit(messages.toList())
                binding.recyclerChat.scrollToPosition(messages.size - 1)
            } catch (e: Exception) {
                if (e is IOException) {
                    val q = offlineStore.enqueuePendingMessage(partnerId, text, replyIdSnapshot)
                    binding.etMessage.text?.clear()
                    setReplyTarget(null)
                    messages.add(buildQueuedMessage(q.id, partnerId, text))
                    binding.tvChatEmpty.visibility = View.GONE
                    msgAdapter.submit(messages.toList())
                    binding.recyclerChat.scrollToPosition(messages.size - 1)
                    Toast.makeText(this@MessagesActivity, "Oflayn rejim: xabar navbatga qo'shildi", Toast.LENGTH_SHORT).show()
                } else {
                    Toast.makeText(this@MessagesActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                }
            } finally {
                binding.btnSendMessage.isEnabled = true
            }
        }
    }

    private fun startPolling() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                while (isActive) {
                    delay(4000)
                    if (partnerId > 0) {
                        runCatching {
                            flushPendingMessages(partnerId)
                            val res = api.getChatThread(partnerId, lastMessageId)
                            updatePartnerStatus(res.partner)
                            var changed = false
                            if (res.updatedMessages.isNotEmpty()) {
                                res.updatedMessages.forEach { upd ->
                                    val idx = messages.indexOfFirst { it.id == upd.id }
                                    if (idx >= 0) {
                                        messages[idx] = upd
                                        changed = true
                                    }
                                }
                            }
                            if (res.messages.isNotEmpty()) {
                                res.messages.forEach { incoming ->
                                    if (messages.none { it.id == incoming.id }) {
                                        messages.add(incoming)
                                        changed = true
                                    }
                                }
                                lastMessageId = maxOf(lastMessageId, messages.filter { it.id > 0 }.maxOfOrNull { it.id } ?: lastMessageId)
                            }
                            if (changed) {
                                offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                                msgAdapter.submit(messages.toList())
                                if (res.messages.isNotEmpty()) {
                                    binding.recyclerChat.scrollToPosition(messages.size - 1)
                                }
                            }
                        }
                    } else {
                        runCatching {
                            val res = api.getConversations()
                            offlineStore.saveConversations(res.conversations)
                            convAdapter.submit(res.conversations)
                        }
                    }
                }
            }
        }
    }

    private class ConversationAdapter(
        private val onClick: (ConversationItem) -> Unit
    ) : RecyclerView.Adapter<ConversationAdapter.Holder>() {

        private var items: List<ConversationItem> = emptyList()

        fun submit(list: List<ConversationItem>) {
            items = list
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
            val b = ItemConversationBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return Holder(b)
        }

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemConversationBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(c: ConversationItem) {
                b.tvConvInitial.text = c.partnerUsername.firstOrNull()?.uppercase() ?: "?"
                b.viewOnlineDot.visibility = if (c.partnerOnline) View.VISIBLE else View.GONE
                b.tvConvTitle.text = if (c.isMuted) "@${c.partnerUsername} 🔇" else "@${c.partnerUsername}"
                b.tvConvPreview.text = c.lastMessage.ifBlank { "Xabar yo'q" }
                b.tvConvTime.text = c.lastAt
                if (c.unreadCount > 0) {
                    b.tvConvUnread.visibility = View.VISIBLE
                    b.tvConvUnread.text = c.unreadCount.toString()
                } else {
                    b.tvConvUnread.visibility = View.GONE
                }
                b.root.setOnClickListener { onClick(c) }
            }
        }
    }

    private fun updatePartnerStatus(partner: ChatPartner) {
        val statusText = when {
            partner.isTyping -> "Yozmoqda..."
            partner.isOnline -> "🟢 Onlayn"
            !partner.lastSeenAt.isNullOrBlank() -> "Oxirgi marta: ${partner.lastSeenAt}"
            else -> ""
        }
        binding.tvChatStatus.text = statusText
        binding.tvChatStatus.visibility = if (statusText.isEmpty()) View.GONE else View.VISIBLE
    }

    private fun toggleVoiceRecord() {
        if (partnerId <= 0) return
        if (isRecording) {
            stopAndSendVoice()
            return
        }
        val granted = ContextCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED
        if (granted) startVoiceRecording()
        else audioPermLauncher.launch(Manifest.permission.RECORD_AUDIO)
    }

    private fun startVoiceRecording() {
        runCatching {
            val file = File(cacheDir, "voice_${System.currentTimeMillis()}.m4a")
            val rec = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) MediaRecorder(this) else @Suppress("DEPRECATION") MediaRecorder()
            rec.setAudioSource(MediaRecorder.AudioSource.MIC)
            rec.setOutputFormat(MediaRecorder.OutputFormat.MPEG_4)
            rec.setAudioEncoder(MediaRecorder.AudioEncoder.AAC)
            rec.setAudioEncodingBitRate(96000)
            rec.setAudioSamplingRate(44100)
            rec.setOutputFile(file.absolutePath)
            rec.prepare()
            rec.start()
            mediaRecorder = rec
            recordingFile = file
            isRecording = true
            binding.btnRecordVoice.iconTint = androidx.core.content.ContextCompat.getColorStateList(this, R.color.badge_red)
        }.onFailure {
            Toast.makeText(this, "Ovoz yozishda xatolik: ${it.localizedMessage}", Toast.LENGTH_SHORT).show()
        }
    }

    private fun stopAndSendVoice() {
        isRecording = false
        binding.btnRecordVoice.iconTint = androidx.core.content.ContextCompat.getColorStateList(this, R.color.text_secondary)
        runCatching { mediaRecorder?.stop() }
        runCatching { mediaRecorder?.release() }
        mediaRecorder = null
        val file = recordingFile ?: return
        recordingFile = null
        if (!file.exists() || file.length() <= 0) return

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val part = MultipartBody.Part.createFormData("audio", file.name, file.asRequestBody("audio/mp4".toMediaTypeOrNull()))
                val replyPart = replyToMsg?.id?.toString()?.toRequestBody("text/plain".toMediaType())
                val ttlPart = if (selectedTtlSeconds > 0) selectedTtlSeconds.toString().toRequestBody("text/plain".toMediaType()) else null
                val res = api.sendMessage(
                    receiverId = partnerId.toString().toRequestBody("text/plain".toMediaType()),
                    content = "".toRequestBody("text/plain".toMediaType()),
                    replyToId = replyPart,
                    ttlSeconds = ttlPart,
                    audio = part
                )
                setReplyTarget(null)
                messages.add(res.message)
                lastMessageId = maxOf(lastMessageId, res.message.id)
                binding.tvChatEmpty.visibility = View.GONE
                offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                applyThreadListToAdapter()
                binding.recyclerChat.scrollToPosition(messages.size - 1)
            } catch (e: Exception) {
                Toast.makeText(this@MessagesActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            } finally {
                file.delete()
            }
        }
    }

    override fun onResume() {
        super.onResume()
        GlobalAudioManager.attachMiniBar(this, bottomMarginDp = 68)
    }

    private fun showChatTransferDialog(partnerUsername: String) {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
        }
        val chkCoins = android.widget.CheckBox(this).apply {
            text = "🪙 Tanga yuborish (belgilanmasa — So'm)"
        }
        val etAmt = EditText(this).apply {
            hint = "Miqdor"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
            setText("5000")
        }
        val etNote = EditText(this).apply {
            hint = "Izoh (ixtiyoriy)"
        }
        chkCoins.setOnCheckedChangeListener { _, isCoins ->
            etAmt.setText(if (isCoins) "10" else "5000")
        }
        box.addView(chkCoins)
        box.addView(etAmt)
        box.addView(etNote)

        AlertDialog.Builder(this)
            .setTitle("💸 @$partnerUsername ga P2P O'tkazma")
            .setView(box)
            .setPositiveButton("Yuborish") { _, _ ->
                val amt = etAmt.text.toString().trim().toLongOrNull() ?: 0L
                val cur = if (chkCoins.isChecked) "coins" else "uzs"
                val note = etNote.text.toString().trim()
                if (amt <= 0L) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        api.walletTransfer(request = WalletTransferRequest(partnerUsername, cur, amt, note))
                    }.onSuccess { r ->
                        Toast.makeText(this@MessagesActivity, r.message ?: "O'tkazildi!", Toast.LENGTH_SHORT).show()
                        openThread(partnerId)
                    }.onFailure { err ->
                        Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun playAudioUrl(url: String) {
        GlobalAudioManager.play(this, url, "🎙 @${activePartnerObj?.username ?: "Suhbat"} ovozli xabari")
    }

    private fun sendImageMessage(uri: Uri) {
        val mime = contentResolver.getType(uri) ?: "image/jpeg"
        val ext = when (mime) {
            "image/gif" -> "gif"
            "image/png" -> "png"
            "image/webp" -> "webp"
            else -> "jpg"
        }
        val file = File(cacheDir, "chat_img_${System.currentTimeMillis()}.$ext")
        contentResolver.openInputStream(uri)?.use { input ->
            file.outputStream().use { out -> input.copyTo(out) }
        }
        if (file.length() <= 0 || file.length() > 5 * 1024 * 1024) {
            file.delete()
            Toast.makeText(this, "Rasm 5 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
            return
        }
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val voFlag = nextMediaViewOnce
                nextMediaViewOnce = false
                val imgPart = MultipartBody.Part.createFormData("image", file.name, file.asRequestBody(mime.toMediaTypeOrNull()))
                val replyPart = replyToMsg?.id?.toString()?.toRequestBody("text/plain".toMediaType())
                val ttlPart = if (selectedTtlSeconds > 0) selectedTtlSeconds.toString().toRequestBody("text/plain".toMediaType()) else null
                val voPart = if (voFlag) "1".toRequestBody("text/plain".toMediaType()) else null
                val res = api.sendMessage(
                    receiverId = partnerId.toString().toRequestBody("text/plain".toMediaType()),
                    content = "".toRequestBody("text/plain".toMediaType()),
                    replyToId = replyPart,
                    ttlSeconds = ttlPart,
                    isViewOnce = voPart,
                    image = imgPart
                )
                setReplyTarget(null)
                binding.tvChatEmpty.visibility = View.GONE
                messages.add(res.message)
                lastMessageId = maxOf(lastMessageId, res.message.id)
                msgAdapter.submit(messages.toList())
                binding.recyclerChat.scrollToPosition(messages.size - 1)
            } catch (e: Exception) {
                Toast.makeText(this@MessagesActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            } finally {
                file.delete()
            }
        }
    }

    private fun toggleChatSearchBar() {
        val show = binding.chatSearchBar.visibility != View.VISIBLE
        binding.chatSearchBar.visibility = if (show) View.VISIBLE else View.GONE
        if (show) {
            binding.etChatSearch.requestFocus()
        } else {
            searchQuery = ""
            binding.etChatSearch.text?.clear()
            applyThreadListToAdapter()
        }
    }

    private fun applyThreadListToAdapter() {
        if (searchQuery.isBlank()) {
            binding.tvChatSearchCount.text = ""
            msgAdapter.submit(messages.toList())
            return
        }
        val q = searchQuery.lowercase()
        val matched = messages.filter {
            !it.isDeleted && (
                it.content.lowercase().contains(q) ||
                    (it.fileName?.lowercase()?.contains(q) == true)
                )
        }
        binding.tvChatSearchCount.text = "${matched.size} ta"
        msgAdapter.submit(matched)
    }

    private fun showPartnerMediaAndProfileSheet() {
        val pName = activePartnerObj?.username ?: binding.tvChatTitle.text.toString().removePrefix("@")
        val imgs = messages.filter { !it.isDeleted && !it.imagePath.isNullOrBlank() }
        val vnotes = messages.filter { !it.isDeleted && !it.videoNotePath.isNullOrBlank() }
        val docs = messages.filter { !it.isDeleted && !it.filePath.isNullOrBlank() }
        val linkRegex = Regex("https?://\\S+", RegexOption.IGNORE_CASE)
        val links = messages.filter { !it.isDeleted }.flatMap { m ->
            linkRegex.findAll(m.content).map { it.value }.toList()
        }.distinct()

        val rootActions = mutableListOf(
            SheetAction("👤", "@$pName profilini ochish", "Profil va postlar") {
                startActivity(
                    Intent(this, ProfileActivity::class.java)
                        .putExtra(ProfileActivity.EXTRA_USER_ID, partnerId)
                )
            },
            SheetAction("🖼", "Umumiy rasmlar (${imgs.size})", "Suhbatdagi barcha rasmlar") {
                if (imgs.isEmpty()) {
                    Toast.makeText(this, "Hali rasmlar yo'q", Toast.LENGTH_SHORT).show()
                } else {
                    showModernBottomSheet(
                        title = "🖼 Rasmlar (${imgs.size})",
                        actions = imgs.reversed().map { m ->
                            val url = RetrofitClient.resolveUrl(m.imagePath, tokenManager)
                            SheetAction("📷", m.content.ifBlank { "Rasm" }.take(40), m.createdAt) {
                                showFullscreenImageViewer(url, m.content.takeIf { it.isNotBlank() })
                            }
                        }
                    )
                }
            },
            SheetAction("⭕", "Video doiralar (${vnotes.size})", "Yuborilgan dumaloq videolar") {
                if (vnotes.isEmpty()) {
                    Toast.makeText(this, "Hali video doiralar yo'q", Toast.LENGTH_SHORT).show()
                } else {
                    showModernBottomSheet(
                        title = "⭕ Video doiralar (${vnotes.size})",
                        actions = vnotes.reversed().map { m ->
                            val url = RetrofitClient.resolveUrl(m.videoNotePath, tokenManager)
                            SheetAction("▶", "Video doiracha", m.createdAt) {
                                showFullscreenVideoPlayer(url)
                            }
                        }
                    )
                }
            },
            SheetAction("📎", "Fayl va hujjatlar (${docs.size})", "PDF, DOC, ZIP hujjatlar") {
                if (docs.isEmpty()) {
                    Toast.makeText(this, "Hali fayllar yo'q", Toast.LENGTH_SHORT).show()
                } else {
                    showModernBottomSheet(
                        title = "📎 Fayllar (${docs.size})",
                        actions = docs.reversed().map { m ->
                            val url = RetrofitClient.resolveUrl(m.filePath, tokenManager)
                            val kb = (m.fileSize / 1024L).coerceAtLeast(1L)
                            SheetAction("📄", m.fileName ?: "Hujjat", "$kb KB • ${m.createdAt}") {
                                runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url))) }
                            }
                        }
                    )
                }
            },
            SheetAction("🔗", "Havolalar (${links.size})", "Yozishmadagi veb linklar") {
                if (links.isEmpty()) {
                    Toast.makeText(this, "Havolalar topilmadi", Toast.LENGTH_SHORT).show()
                } else {
                    showModernBottomSheet(
                        title = "🔗 Havolalar (${links.size})",
                        actions = links.map { url ->
                            SheetAction("🌐", url.take(48), "Brauzerda ochish") {
                                runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url))) }
                            }
                        }
                    )
                }
            }
        )
        showModernBottomSheet(
            title = "@$pName • Chat ma'lumotlari",
            subtitle = "Umumiy media galereyasi va profil",
            actions = rootActions
        )
    }

    private fun showAttachChooserSheet() {
        val voLabel = if (nextMediaViewOnce) "💣 1x Ko'rish: YOQILGAN (O'chirish)" else "👁 1 marta ko'rish (View-Once)"
        showModernBottomSheet(
            title = "Media, O'yinlar va Fayllar",
            subtitle = if (nextMediaViewOnce) "Keyingi rasm yoki video doira 1 marta ochiladi" else "Rasm, dumaloq video, hujjat yoki mini-o'yin",
            actions = listOf(
                SheetAction("💣", voLabel, "Keyingi rasm/video doiraga amal qiladi") {
                    nextMediaViewOnce = !nextMediaViewOnce
                    Toast.makeText(
                        this,
                        if (nextMediaViewOnce) "💣 Keyingi media 1 marta ko'riladi" else "Oddiy media rejimi",
                        Toast.LENGTH_SHORT
                    ).show()
                    showAttachChooserSheet()
                },
                SheetAction("🎮", "Mini-o'yin: X-O (Tic-Tac-Toe)", "Suhbatdosh bilan o'ynash") {
                    startChatGame("xo")
                },
                SheetAction("✊", "Mini-o'yin: Tosh-Qaychi-Qog'oz", "Yashirin yurish yuborish") {
                    showRpsStartPicker()
                },
                SheetAction("🖼", "Rasm / GIF yuborish", "Galereyadan JPG, PNG, WEBP yoki GIF") {
                    (application as? MiloApplication)?.suppressNextLockOnce()
                    chatImagePicker.launch("image/*")
                },
                SheetAction("⭕", "Video doiracha yozish (Kamera)", "Kamera bilan qisqa video yozish") {
                    launchCameraVideoNote()
                },
                SheetAction("🎬", "Video doiracha (Galereyadan)", "Tayyor qisqa videoni dumaloq xabar qilish") {
                    (application as? MiloApplication)?.suppressNextLockOnce()
                    videoNotePicker.launch("video/*")
                },
                SheetAction("📎", "Fayl / Hujjat yuborish", "PDF, DOCX, ZIP, APK (max 10 MB)") {
                    (application as? MiloApplication)?.suppressNextLockOnce()
                    docPicker.launch(arrayOf("*/*"))
                }
            )
        )
    }

    private fun launchCameraVideoNote() {
        val granted = ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
        if (!granted) {
            cameraPermLauncher.launch(Manifest.permission.CAMERA)
            return
        }
        val temp = File(cacheDir, "vnote_cam_${System.currentTimeMillis()}.mp4")
        val uri = FileProvider.getUriForFile(this, "${packageName}.fileprovider", temp)
        pendingVideoCaptureFile = temp
        (application as? MiloApplication)?.suppressNextLockOnce()
        captureVideoNoteLauncher.launch(uri)
    }

    private fun sendVideoNoteFromUri(uri: Uri) {
        val mime = contentResolver.getType(uri) ?: "video/mp4"
        val ext = if (mime.contains("webm")) "webm" else "mp4"
        val file = File(cacheDir, "vnote_${System.currentTimeMillis()}.$ext")
        contentResolver.openInputStream(uri)?.use { input ->
            file.outputStream().use { out -> input.copyTo(out) }
        }
        if (file.length() <= 0 || file.length() > 15L * 1024 * 1024) {
            file.delete()
            Toast.makeText(this, "Video doira 15 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
            return
        }
        uploadVideoNoteFile(file, mime)
    }

    private fun uploadVideoNoteFile(file: File, mime: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val voFlag = nextMediaViewOnce
                nextMediaViewOnce = false
                val part = MultipartBody.Part.createFormData(
                    "video_note",
                    file.name,
                    file.asRequestBody(mime.toMediaTypeOrNull())
                )
                val replyPart = replyToMsg?.id?.toString()?.toRequestBody("text/plain".toMediaType())
                val ttlPart = if (selectedTtlSeconds > 0) selectedTtlSeconds.toString().toRequestBody("text/plain".toMediaType()) else null
                val voPart = if (voFlag) "1".toRequestBody("text/plain".toMediaType()) else null
                val res = api.sendMessage(
                    receiverId = partnerId.toString().toRequestBody("text/plain".toMediaType()),
                    content = "".toRequestBody("text/plain".toMediaType()),
                    replyToId = replyPart,
                    ttlSeconds = ttlPart,
                    isViewOnce = voPart,
                    videoNote = part
                )
                setReplyTarget(null)
                binding.tvChatEmpty.visibility = View.GONE
                messages.add(res.message)
                lastMessageId = maxOf(lastMessageId, res.message.id)
                offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                applyThreadListToAdapter()
                binding.recyclerChat.scrollToPosition(messages.size - 1)
            } catch (e: Exception) {
                Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(e), Toast.LENGTH_SHORT).show()
            } finally {
                file.delete()
            }
        }
    }

    private fun sendDocumentFromUri(uri: Uri) {
        val mime = contentResolver.getType(uri) ?: "application/octet-stream"
        val origName = resolveDisplayName(uri).replace(Regex("[^a-zA-Z0-9._-]"), "_")
        val safeName = origName.ifBlank { "hujjat_${System.currentTimeMillis()}" }
        val file = File(cacheDir, "${System.currentTimeMillis()}_$safeName")
        contentResolver.openInputStream(uri)?.use { input ->
            file.outputStream().use { out -> input.copyTo(out) }
        }
        if (file.length() <= 0 || file.length() > 10L * 1024 * 1024) {
            file.delete()
            Toast.makeText(this, "Fayl hajmi 10 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
            return
        }
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val part = MultipartBody.Part.createFormData(
                    "document",
                    safeName,
                    file.asRequestBody(mime.toMediaTypeOrNull())
                )
                val replyPart = replyToMsg?.id?.toString()?.toRequestBody("text/plain".toMediaType())
                val ttlPart = if (selectedTtlSeconds > 0) selectedTtlSeconds.toString().toRequestBody("text/plain".toMediaType()) else null
                val res = api.sendMessage(
                    receiverId = partnerId.toString().toRequestBody("text/plain".toMediaType()),
                    content = "".toRequestBody("text/plain".toMediaType()),
                    replyToId = replyPart,
                    ttlSeconds = ttlPart,
                    document = part
                )
                setReplyTarget(null)
                binding.tvChatEmpty.visibility = View.GONE
                messages.add(res.message)
                lastMessageId = maxOf(lastMessageId, res.message.id)
                offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                applyThreadListToAdapter()
                binding.recyclerChat.scrollToPosition(messages.size - 1)
            } catch (e: Exception) {
                Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(e), Toast.LENGTH_SHORT).show()
            } finally {
                file.delete()
            }
        }
    }

    private fun resolveDisplayName(uri: Uri): String {
        contentResolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { c ->
            if (c.moveToFirst()) {
                val name = c.getString(0)
                if (!name.isNullOrBlank()) return name
            }
        }
        return uri.lastPathSegment?.substringAfterLast('/') ?: "file"
    }

    private fun showNewChatUserPicker() {
        val et = EditText(this).apply {
            hint = "Username yoki ism..."
            setPadding(40, 24, 40, 16)
        }
        AlertDialog.Builder(this)
            .setTitle("Yangi suhbat")
            .setView(et)
            .setPositiveButton("Qidirish") { _, _ ->
                val q = et.text.toString().trim()
                if (q.isEmpty()) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.search(q, type = "users", limit = 15)
                        if (res.users.isEmpty()) {
                            Toast.makeText(this@MessagesActivity, "Foydalanuvchi topilmadi", Toast.LENGTH_SHORT).show()
                            return@runCatching
                        }
                        showModernBottomSheet(
                            title = "Suhbatdoshni tanlang",
                            subtitle = "\"$q\" bo'yicha natijalar",
                            actions = res.users.map { u ->
                                SheetAction("👤", "@${u.username}", "${u.followersCount} obunachi") {
                                    partnerId = u.id
                                    openThread(u.id)
                                }
                            }
                        )
                    }.onFailure {
                        Toast.makeText(this@MessagesActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showMessageOptions(msg: DirectMessage) {
        val actions = mutableListOf(
            SheetAction("↩", "Javob berish") { setReplyTarget(msg) }
        )
        if (!msg.isDeleted) {
            actions.add(SheetAction("❤️", "Reaksiya qoldirish", "❤️ 🔥 😂 👍 😮") { showReactionPicker(msg) })
            actions.add(SheetAction("➡", "Yo'naltirish (Forward)") { showForwardDialog(msg) })
            if (msg.content.isNotBlank() && msg.messageType != "game") {
                actions.add(SheetAction("🌐", "Tarjima qilish") { translateChatMessage(msg) })
            }
        }
        if (msg.isMine && !msg.isDeleted) {
            actions.add(SheetAction("✎", "Tahrirlash") { promptEditMessage(msg) })
            actions.add(SheetAction("🗑", "Hammada o'chirish", isDestructive = true) { confirmDeleteMessage(msg) })
        }
        showModernBottomSheet("Xabar amallari", null, actions)
    }

    private fun showForwardDialog(msg: DirectMessage) {
        val list = cachedConversations.ifEmpty { offlineStore.loadConversations() }
        if (list.isEmpty()) {
            Toast.makeText(this, "Yo'naltirish uchun suhbatdosh topilmadi", Toast.LENGTH_SHORT).show()
            return
        }
        val names = list.map { "@${it.partnerUsername}" }.toTypedArray()
        AlertDialog.Builder(this)
            .setTitle("➡ Xabarni kimga yo'naltirasiz?")
            .setItems(names) { _, idx ->
                val target = list[idx]
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        api.forwardMessage(request = ForwardMessageRequest(msg.id, target.partnerId))
                    }.onSuccess { r ->
                        Toast.makeText(this@MessagesActivity, r.message ?: "@${target.partnerUsername} ga yo'naltirildi", Toast.LENGTH_SHORT).show()
                    }.onFailure { err ->
                        Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun promptEditMessage(msg: DirectMessage) {
        val et = EditText(this).apply { setText(msg.content) }
        AlertDialog.Builder(this)
            .setTitle("Xabarni tahrirlash")
            .setView(et)
            .setPositiveButton("Saqlash") { _, _ ->
                val newText = et.text.toString().trim()
                if (newText.isBlank()) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.editMessage(request = EditMessageRequest(msg.id, newText))
                        val i = messages.indexOfFirst { it.id == msg.id }
                        if (i >= 0) {
                            messages[i] = res.message
                            msgAdapter.submit(messages.toList())
                        }
                    }.onFailure {
                        Toast.makeText(this@MessagesActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun confirmDeleteMessage(msg: DirectMessage) {
        AlertDialog.Builder(this)
            .setTitle("Xabarni o'chirish")
            .setMessage("Ushbu xabar hamma uchun o'chirilsinmi?")
            .setPositiveButton("O'chirish") { _, _ ->
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        api.deleteMessage(request = DeleteMessageRequest(msg.id))
                        val i = messages.indexOfFirst { it.id == msg.id }
                        if (i >= 0) {
                            messages[i] = messages[i].copy(
                                content = "",
                                imagePath = null,
                                audioPath = null,
                                isDeleted = true
                            )
                            msgAdapter.submit(messages.toList())
                        }
                    }.onFailure {
                        Toast.makeText(this@MessagesActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showTtlPicker() {
        val labels = arrayOf("∞ Doimiy", "30 soniya", "5 daqiqa", "1 soat", "24 soat")
        val secs = intArrayOf(0, 30, 300, 3600, 86400)
        AlertDialog.Builder(this)
            .setTitle("⏱ Yo'qoluvchi xabar taymeri")
            .setItems(labels) { _, idx ->
                selectedTtlSeconds = secs[idx]
                val tintRes = if (selectedTtlSeconds > 0) R.color.brand_primary else R.color.text_secondary
                binding.btnMsgTtl.iconTint = androidx.core.content.ContextCompat.getColorStateList(this@MessagesActivity, tintRes)
            }
            .show()
    }

    private fun showStickerPicker() {
        if (partnerId <= 0) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val stickers = api.getStickers().stickers
                if (stickers.isEmpty()) return@runCatching
                val labels = stickers.map { "${it.emoji} ${it.label}" }.toTypedArray()
                AlertDialog.Builder(this@MessagesActivity)
                    .setTitle("😄 Stiker tanlang")
                    .setItems(labels) { _, idx ->
                        val st = stickers[idx]
                        lifecycleScope.launch {
                            runCatching {
                                val ttlPart = if (selectedTtlSeconds > 0) selectedTtlSeconds.toString().toRequestBody("text/plain".toMediaType()) else null
                                val res = api.sendMessage(
                                    receiverId = partnerId.toString().toRequestBody("text/plain".toMediaType()),
                                    content = "".toRequestBody("text/plain".toMediaType()),
                                    replyToId = replyToMsg?.id?.toString()?.toRequestBody("text/plain".toMediaType()),
                                    stickerCode = st.code.toRequestBody("text/plain".toMediaType()),
                                    ttlSeconds = ttlPart
                                )
                                setReplyTarget(null)
                                messages.add(res.message)
                                lastMessageId = maxOf(lastMessageId, res.message.id)
                                offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                                msgAdapter.submit(messages.toList())
                                binding.recyclerChat.scrollToPosition(messages.size - 1)
                                val gifPath = ShopStyleHelper.giftGifAssetPath(st.code.ifBlank { st.emoji })
                                if (gifPath.isNotEmpty()) {
                                    showGiftCelebration(
                                        gifUrl = RetrofitClient.resolveUrl(gifPath, tokenManager),
                                        emoji = st.emoji,
                                        title = "${st.emoji} ${st.label}",
                                        subtitle = "Animatsiyali stiker yuborildi"
                                    )
                                }
                            }
                        }
                    }
                    .show()
            }
        }
    }

    private fun showReactionPicker(msg: DirectMessage) {
        val emojis = arrayOf("❤️", "🔥", "😂", "👍", "😮")
        AlertDialog.Builder(this)
            .setTitle("Reaksiya")
            .setItems(emojis) { _, idx ->
                val emoji = emojis[idx]
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.reactMessage(request = ReactMessageRequest(msg.id, emoji))
                        val i = messages.indexOfFirst { it.id == msg.id }
                        if (i >= 0) {
                            messages[i] = messages[i].copy(reactions = res.reactions)
                            msgAdapter.submit(messages.toList())
                        }
                    }
                }
            }
            .show()
    }

    override fun onDestroy() {
        runCatching { mediaRecorder?.release() }
        runCatching { mediaPlayer?.release() }
        super.onDestroy()
    }

    private fun translateChatMessage(msg: DirectMessage) {
        val cur = tokenManager.getLanguage()
        val target = if (cur == "uz") "en" else cur
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.translateText(request = TranslateRequest(msg.content, target))
                AlertDialog.Builder(this@MessagesActivity)
                    .setTitle("🌐 Tarjima (${target.uppercase()})")
                    .setMessage(res.translatedText.ifBlank { msg.content })
                    .setPositiveButton("Yopish", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun openViewOnceMedia(msg: DirectMessage) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.viewOnceMessage(request = ViewOnceOpenRequest(msg.id))
                val idx = messages.indexOfFirst { it.id == msg.id }
                if (idx >= 0) {
                    messages[idx] = messages[idx].copy(isViewed = true, imagePath = null, videoNotePath = null)
                    offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                    applyThreadListToAdapter()
                }
                if (!res.imagePath.isNullOrBlank()) {
                    showFullscreenImageViewer(RetrofitClient.resolveUrl(res.imagePath, tokenManager), "💣 Bir martalik rasm")
                } else if (!res.videoNotePath.isNullOrBlank()) {
                    showFullscreenVideoPlayer(RetrofitClient.resolveUrl(res.videoNotePath, tokenManager))
                } else {
                    Toast.makeText(this@MessagesActivity, "Media topilmadi", Toast.LENGTH_SHORT).show()
                }
            }.onFailure {
                Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(it), Toast.LENGTH_LONG).show()
            }
        }
    }

    private fun showRpsStartPicker() {
        val moves = arrayOf("rock", "scissors", "paper")
        val labels = arrayOf("🪨 Tosh", "✂️ Qaychi", "📄 Qog'oz")
        AlertDialog.Builder(this)
            .setTitle("✊ Yurishingizni tanlang")
            .setItems(labels) { _, idx ->
                startChatGame("rps", moves[idx])
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun startChatGame(type: String, move: String? = null) {
        if (partnerId <= 0) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.startChatGame(request = ChatGameStartRequest(partnerId, type, move))
                binding.tvChatEmpty.visibility = View.GONE
                messages.add(res.message)
                lastMessageId = maxOf(lastMessageId, res.message.id)
                offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                applyThreadListToAdapter()
                binding.recyclerChat.scrollToPosition(messages.size - 1)
            }.onFailure {
                Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun playChatGameMove(msg: DirectMessage, cell: Int?, rpsMove: String?) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.moveChatGame(request = ChatGameMoveRequest(msg.id, cell, rpsMove))
                val idx = messages.indexOfFirst { it.id == msg.id }
                if (idx >= 0 && res.gameData != null) {
                    messages[idx] = messages[idx].copy(gameData = res.gameData)
                    offlineStore.saveThread(partnerId, messages.filter { it.id > 0 })
                    applyThreadListToAdapter()
                }
            }.onFailure {
                Toast.makeText(this@MessagesActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private class MessageAdapter(
        private val currentUserId: Int,
        private val onPlayAudio: (String) -> Unit,
        private val onLongClickMessage: (DirectMessage) -> Unit,
        private val onOpenViewOnce: (DirectMessage) -> Unit,
        private val onGameMove: (DirectMessage, Int?, String?) -> Unit
    ) : RecyclerView.Adapter<MessageAdapter.Holder>() {

        private var items: List<DirectMessage> = emptyList()

        fun submit(list: List<DirectMessage>) {
            items = list
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
            val b = ItemMessageBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return Holder(b)
        }

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemMessageBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(m: DirectMessage) {
                val sidePad = (b.root.resources.displayMetrics.density * 56).toInt()
                val params = b.msgBubble.layoutParams as LinearLayout.LayoutParams
                params.width = ViewGroup.LayoutParams.WRAP_CONTENT
                params.gravity = if (m.isMine) Gravity.END else Gravity.START
                params.setMargins(if (m.isMine) sidePad else 0, 0, if (m.isMine) 0 else sidePad, 0)
                b.msgBubble.layoutParams = params
                b.tvMsgText.maxWidth = (b.root.resources.displayMetrics.widthPixels * 0.72).toInt()
                b.tvMsgReplyQuote.maxWidth = (b.root.resources.displayMetrics.widthPixels * 0.70).toInt()
                b.msgBubble.setBackgroundResource(
                    if (m.isMine) R.drawable.bg_bubble_mine else R.drawable.bg_bubble_other
                )

                if (m.replyTo != null && !m.isDeleted) {
                    val quoteSnippet = m.replyTo.content.ifBlank { "[Media]" }
                    b.tvMsgReplyQuote.text = "↩ @${m.replyTo.username}: $quoteSnippet"
                    b.tvMsgReplyQuote.visibility = View.VISIBLE
                } else {
                    b.tvMsgReplyQuote.visibility = View.GONE
                }

                if (m.isDeleted) {
                    b.tvMsgText.visibility = View.VISIBLE
                    b.tvMsgText.text = "🚫 Xabar o'chirildi"
                    b.ivMsgStickerGif.visibility = View.GONE
                    b.tvMsgSticker.visibility = View.GONE
                    b.tvMsgExpires.visibility = View.GONE
                    b.ivMsgImage.visibility = View.GONE
                    b.msgVideoNoteCard.visibility = View.GONE
                    b.msgDocBox.visibility = View.GONE
                    b.btnMsgPlayAudio.visibility = View.GONE
                    b.tvMsgReactions.visibility = View.GONE
                    b.msgViewOnceBox.visibility = View.GONE
                    b.msgGameBox.visibility = View.GONE
                } else {
                    b.tvMsgText.visibility = if (m.content.isBlank()) View.GONE else View.VISIBLE
                    b.tvMsgText.text = m.content

                    if (m.isViewOnce) {
                        b.msgViewOnceBox.visibility = View.VISIBLE
                        when {
                            m.isViewed -> {
                                b.tvMsgViewOnceStatus.text = "🌫 Media 1 marta ko'rildi va yopildi"
                                b.btnMsgViewOnceOpen.visibility = View.GONE
                            }
                            !m.isMine -> {
                                b.tvMsgViewOnceStatus.text = "💣 Bir martalik media"
                                b.btnMsgViewOnceOpen.visibility = View.VISIBLE
                                b.btnMsgViewOnceOpen.setOnClickListener { onOpenViewOnce(m) }
                            }
                            else -> {
                                b.tvMsgViewOnceStatus.text = "💣 1x ko'rishga yuborildi"
                                b.btnMsgViewOnceOpen.visibility = View.GONE
                            }
                        }
                    } else {
                        b.msgViewOnceBox.visibility = View.GONE
                    }

                    val gd = m.gameData
                    if (m.messageType == "transfer" && gd != null) {
                        val ctx = b.root.context
                        b.tvMsgText.visibility = View.GONE
                        b.msgGameBox.visibility = View.VISIBLE
                        b.msgGameBox.removeAllViews()
                        val amtLabel = if (gd.currency == "coins") "${gd.amount} 🪙" else "${gd.amount} so'm"
                        b.msgGameBox.addView(TextView(ctx).apply {
                            text = "💸 P2P O'tkazma"
                            textSize = 11.5f
                            setTextColor(android.graphics.Color.parseColor("#10B981"))
                            setTypeface(typeface, android.graphics.Typeface.BOLD)
                        })
                        b.msgGameBox.addView(TextView(ctx).apply {
                            text = amtLabel
                            textSize = 17f
                            setTextColor(androidx.core.content.ContextCompat.getColor(ctx, R.color.text_primary))
                            setTypeface(typeface, android.graphics.Typeface.BOLD)
                        })
                        if (!gd.note.isNullOrBlank()) {
                            b.msgGameBox.addView(TextView(ctx).apply {
                                text = gd.note
                                textSize = 12.5f
                                setTextColor(androidx.core.content.ContextCompat.getColor(ctx, R.color.text_secondary))
                            })
                        }
                    } else if (m.messageType == "game" && gd != null) {
                        val ctx = b.root.context
                        val density = ctx.resources.displayMetrics.density
                        b.msgGameBox.visibility = View.VISIBLE
                        b.msgGameBox.removeAllViews()
                        if (gd.type == "xo") {
                            for (r in 0..2) {
                                val row = LinearLayout(ctx).apply { orientation = LinearLayout.HORIZONTAL }
                                for (c in 0..2) {
                                    val idx = r * 3 + c
                                    val mark = gd.board.getOrNull(idx)
                                    val canTap = gd.status == "active" && gd.turnId == currentUserId && mark == null
                                    row.addView(Button(ctx).apply {
                                        text = mark ?: "·"
                                        textSize = 15f
                                        isAllCaps = false
                                        isEnabled = canTap
                                        val sz = (46 * density).toInt()
                                        layoutParams = LinearLayout.LayoutParams(sz, sz).apply {
                                            setMargins((2 * density).toInt(), (2 * density).toInt(), (2 * density).toInt(), (2 * density).toInt())
                                        }
                                        setPadding(0, 0, 0, 0)
                                        setOnClickListener { onGameMove(m, idx, null) }
                                    })
                                }
                                b.msgGameBox.addView(row)
                            }
                        } else if (gd.type == "rps") {
                            val moveLabel: (String?) -> String = { mv ->
                                when (mv) {
                                    "rock" -> "🪨 Tosh"
                                    "scissors" -> "✂️ Qaychi"
                                    "paper" -> "📄 Qog'oz"
                                    "hidden" -> "🔒 Yashirin"
                                    else -> "⏳"
                                }
                            }
                            b.msgGameBox.addView(TextView(ctx).apply {
                                text = "Boshlovchi: ${moveLabel(gd.p1Move)} | Raqib: ${moveLabel(gd.p2Move)}"
                                textSize = 12.5f
                                setPadding(0, 0, 0, (6 * density).toInt())
                            })
                            if (gd.status == "waiting" && gd.p2 == currentUserId) {
                                val row = LinearLayout(ctx).apply { orientation = LinearLayout.HORIZONTAL }
                                listOf("rock" to "🪨", "scissors" to "✂️", "paper" to "📄").forEach { (code, ico) ->
                                    row.addView(Button(ctx).apply {
                                        text = ico
                                        isAllCaps = false
                                        layoutParams = LinearLayout.LayoutParams((48 * density).toInt(), (38 * density).toInt()).apply {
                                            marginEnd = (4 * density).toInt()
                                        }
                                        setPadding(0, 0, 0, 0)
                                        setOnClickListener { onGameMove(m, null, code) }
                                    })
                                }
                                b.msgGameBox.addView(row)
                            }
                        }
                        val statusStr = when {
                            gd.draw -> "🤝 Durrang!"
                            gd.winnerId != null && gd.winnerId == currentUserId -> "🏆 Siz yutdingiz!"
                            gd.winnerId != null -> "😔 Raqib yutdi"
                            gd.type == "xo" && gd.turnId == currentUserId -> "🟢 Sizning navbatingiz"
                            gd.type == "xo" -> "⏳ Raqib navbati"
                            gd.status == "waiting" && gd.p2 == currentUserId -> "👇 Javob bering"
                            else -> "⏳ Raqib javobi kutilmoqda"
                        }
                        b.msgGameBox.addView(TextView(ctx).apply {
                            text = statusStr
                            textSize = 12f
                            setTypeface(typeface, android.graphics.Typeface.BOLD)
                            setPadding(0, (4 * density).toInt(), 0, 0)
                        })
                    } else {
                        b.msgGameBox.visibility = View.GONE
                    }

                    if (m.sticker != null) {
                        val gifPath = ShopStyleHelper.giftGifAssetPath(m.sticker.code.ifBlank { m.sticker.emoji })
                        if (gifPath.isNotEmpty()) {
                            b.ivMsgStickerGif.visibility = View.VISIBLE
                            b.ivMsgStickerGif.load(RetrofitClient.resolveUrl(gifPath))
                        } else {
                            b.ivMsgStickerGif.visibility = View.GONE
                        }
                        b.tvMsgSticker.visibility = View.VISIBLE
                        b.tvMsgSticker.text = "${m.sticker.emoji} ${m.sticker.label}"
                    } else {
                        b.ivMsgStickerGif.visibility = View.GONE
                        b.tvMsgSticker.visibility = View.GONE
                    }

                    if (!m.expiresAt.isNullOrBlank()) {
                        b.tvMsgExpires.visibility = View.VISIBLE
                        b.tvMsgExpires.text = "⏱ ${m.expiresAt} gacha"
                    } else {
                        b.tvMsgExpires.visibility = View.GONE
                    }

                    if (!m.imagePath.isNullOrBlank()) {
                        val imgUrl = RetrofitClient.resolveUrl(m.imagePath)
                        b.ivMsgImage.visibility = View.VISIBLE
                        b.ivMsgImage.load(imgUrl) { crossfade(true) }
                        b.ivMsgImage.setOnClickListener {
                            b.root.context.showFullscreenImageViewer(imgUrl, m.content.takeIf { it.isNotBlank() })
                        }
                    } else {
                        b.ivMsgImage.visibility = View.GONE
                        b.ivMsgImage.setOnClickListener(null)
                    }

                    if (!m.videoNotePath.isNullOrBlank()) {
                        val vUrl = RetrofitClient.resolveUrl(m.videoNotePath)
                        b.msgVideoNoteCard.visibility = View.VISIBLE
                        b.msgVideoNoteCard.setOnClickListener {
                            b.root.context.showFullscreenVideoPlayer(vUrl)
                        }
                    } else {
                        b.msgVideoNoteCard.visibility = View.GONE
                        b.msgVideoNoteCard.setOnClickListener(null)
                    }

                    if (!m.filePath.isNullOrBlank()) {
                        val fUrl = RetrofitClient.resolveUrl(m.filePath)
                        val kb = (m.fileSize / 1024L).coerceAtLeast(1L)
                        b.msgDocBox.visibility = View.VISIBLE
                        b.tvMsgDocTitle.text = "📎 ${m.fileName?.ifBlank { "Hujjat" } ?: "Hujjat"} ($kb KB)"
                        b.msgDocBox.setOnClickListener {
                            runCatching {
                                b.root.context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(fUrl)))
                            }
                        }
                    } else {
                        b.msgDocBox.visibility = View.GONE
                        b.msgDocBox.setOnClickListener(null)
                    }

                    if (!m.audioPath.isNullOrBlank()) {
                        b.btnMsgPlayAudio.visibility = View.VISIBLE
                        b.btnMsgPlayAudio.setOnClickListener { onPlayAudio(m.audioPath) }
                    } else {
                        b.btnMsgPlayAudio.visibility = View.GONE
                    }

                    if (m.reactions.isNotEmpty()) {
                        b.tvMsgReactions.visibility = View.VISIBLE
                        b.tvMsgReactions.text = m.reactions.joinToString(" ")
                    } else {
                        b.tvMsgReactions.visibility = View.GONE
                    }
                }

                val editedTag = if (!m.isDeleted && !m.updatedAt.isNullOrBlank()) " (tahr.)" else ""
                val readMark = if (m.isMine && !m.isDeleted) (if (m.isRead) " ✓✓" else " ✓") else ""
                b.tvMsgMeta.text = m.createdAt + editedTag + readMark

                b.root.setOnLongClickListener {
                    onLongClickMessage(m)
                    true
                }
            }
        }
    }

    companion object {
        const val EXTRA_USER_ID = "extra_user_id"
    }
}
