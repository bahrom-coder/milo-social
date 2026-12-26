package uz.socialmvp.app.ui.groups

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.os.Bundle
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.CheckBox
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import coil.load
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.RequestBody.Companion.toRequestBody
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.GroupCreateRequest
import uz.socialmvp.app.data.model.GroupDeleteMessageRequest
import uz.socialmvp.app.data.model.GroupIdRequest
import uz.socialmvp.app.data.model.GroupInfo
import uz.socialmvp.app.data.model.GroupJoinInviteRequest
import uz.socialmvp.app.data.model.GroupManageMemberRequest
import uz.socialmvp.app.data.model.GroupMessageDto
import uz.socialmvp.app.data.model.GroupPollCreateRequest
import uz.socialmvp.app.data.model.GroupUpdateInfoRequest
import uz.socialmvp.app.data.model.GroupVotePollRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityGroupsBinding
import uz.socialmvp.app.databinding.ItemListCardBinding
import uz.socialmvp.app.databinding.ItemMessageBinding
import uz.socialmvp.app.ui.common.GlobalAudioManager

class GroupsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityGroupsBinding
    private lateinit var tokenManager: TokenManager

    private var activeGroupId = 0
    private var activeGroupMeta: GroupInfo? = null
    private var lastMsgId = 0
    private val groupMessages = mutableListOf<GroupMessageDto>()
    private lateinit var groupListAdapter: GroupListAdapter
    private lateinit var msgAdapter: GroupMsgAdapter

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityGroupsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        groupListAdapter = GroupListAdapter { g -> openGroup(g.id) }
        msgAdapter = GroupMsgAdapter(
            onPlayAudio = { path, sender ->
                val url = RetrofitClient.resolveUrl(path, tokenManager)
                GlobalAudioManager.play(this, url, "🎙 ${activeGroupMeta?.name ?: "Guruh"} (@$sender)")
            },
            onVotePoll = { msgId, optIdx -> votePoll(msgId, optIdx) },
            onLongClickMsg = { m -> showGroupMsgActionsDialog(m) }
        )

        binding.recyclerGroups.layoutManager = LinearLayoutManager(this)

        binding.btnBack.setOnClickListener {
            if (activeGroupId > 0) {
                activeGroupId = 0
                activeGroupMeta = null
                showGroupsList()
            } else {
                finish()
            }
        }

        binding.btnJoinInvite.setOnClickListener { showJoinInviteDialog() }
        binding.btnNewGroup.setOnClickListener { showCreateDialog() }
        binding.btnSendGroupMsg.setOnClickListener { sendMessage() }
        binding.btnGroupPoll.setOnClickListener { showCreatePollDialog() }

        showGroupsList()
        startPolling()
    }

    override fun onResume() {
        super.onResume()
        GlobalAudioManager.attachMiniBar(this, bottomMarginDp = if (activeGroupId > 0) 68 else 16)
    }

    private fun showGroupsList() {
        binding.tvGroupTitle.text = "Guruhlar va Kanallar"
        binding.tvGroupDesc.visibility = View.GONE
        binding.btnJoinInvite.visibility = View.VISIBLE
        binding.btnNewGroup.visibility = View.VISIBLE
        binding.btnGroupMute.visibility = View.GONE
        binding.btnGroupManage.visibility = View.GONE
        binding.btnJoinLeaveGroup.visibility = View.GONE
        binding.groupInputBar.visibility = View.GONE
        binding.recyclerGroups.adapter = groupListAdapter
        loadGroups()
    }

    private fun loadGroups() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getGroups()
                groupListAdapter.submit(res.groups)
            }.onFailure {
                Toast.makeText(this@GroupsActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun openGroup(gid: Int) {
        activeGroupId = gid
        lastMsgId = 0
        groupMessages.clear()
        binding.btnJoinInvite.visibility = View.GONE
        binding.btnNewGroup.visibility = View.GONE
        binding.recyclerGroups.adapter = msgAdapter

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getGroupThread(gid, 0)
                val g = res.group
                activeGroupMeta = g
                val icon = if (g.kind == "channel") "📢" else "👥"
                val badges = buildString {
                    if (g.isVerified) append(" ✓")
                    if (g.isFrozen) append(" 🔒")
                }
                binding.tvGroupTitle.text = "$icon ${g.name}$badges"
                val descStr = if (g.isFrozen) {
                    "🔒 Platforma administratori tomonidan vaqtincha muzlatilgan"
                } else {
                    g.description.orEmpty()
                }
                binding.tvGroupDesc.text = descStr
                binding.tvGroupDesc.visibility = if (descStr.isBlank()) View.GONE else View.VISIBLE

                if (g.isMember) {
                    binding.btnGroupMute.visibility = View.VISIBLE
                    binding.btnGroupMute.text = if (g.isMuted) "🔇" else "🔔"
                    binding.btnGroupMute.setOnClickListener {
                        lifecycleScope.launch {
                            runCatching {
                                api.toggleGroupMute(request = GroupIdRequest(gid))
                            }.onSuccess { mr ->
                                binding.btnGroupMute.text = if (mr.isMuted) "🔇" else "🔔"
                                Toast.makeText(this@GroupsActivity, mr.message ?: "Saqlandi", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                } else {
                    binding.btnGroupMute.visibility = View.GONE
                }

                if (g.isMember || g.isAdmin) {
                    binding.btnGroupManage.visibility = View.VISIBLE
                    binding.btnGroupManage.setOnClickListener { showGroupManageDialog(g) }
                } else {
                    binding.btnGroupManage.visibility = View.GONE
                }

                if (g.isOwner) {
                    binding.btnJoinLeaveGroup.visibility = View.GONE
                } else {
                    binding.btnJoinLeaveGroup.visibility = View.VISIBLE
                    binding.btnJoinLeaveGroup.text = if (g.isMember) "Chiqish" else "Qo'shilish"
                    binding.btnJoinLeaveGroup.setOnClickListener {
                        lifecycleScope.launch {
                            runCatching {
                                api.toggleJoinGroup(request = GroupIdRequest(gid))
                                openGroup(gid)
                            }
                        }
                    }
                }

                binding.groupInputBar.visibility = if (g.canPost) View.VISIBLE else View.GONE
                groupMessages.addAll(res.messages)
                lastMsgId = groupMessages.lastOrNull()?.id ?: 0
                msgAdapter.submit(groupMessages.toList())
                if (groupMessages.isNotEmpty()) {
                    binding.recyclerGroups.scrollToPosition(groupMessages.size - 1)
                }
            }.onFailure {
                Toast.makeText(this@GroupsActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun sendMessage() {
        val text = binding.etGroupMsg.text?.toString()?.trim().orEmpty()
        if (text.isEmpty() || activeGroupId <= 0) return
        binding.btnSendGroupMsg.isEnabled = false
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.sendGroupMessage(
                    groupId = activeGroupId.toString().toRequestBody("text/plain".toMediaType()),
                    content = text.toRequestBody("text/plain".toMediaType())
                )
                binding.etGroupMsg.text?.clear()
                groupMessages.add(res.message)
                lastMsgId = maxOf(lastMsgId, res.message.id)
                msgAdapter.submit(groupMessages.toList())
                binding.recyclerGroups.scrollToPosition(groupMessages.size - 1)
            } catch (e: Exception) {
                Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(e), Toast.LENGTH_SHORT).show()
            } finally {
                binding.btnSendGroupMsg.isEnabled = true
            }
        }
    }

    private fun votePoll(msgId: Int, optIdx: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.voteGroupPoll(request = GroupVotePollRequest(msgId, optIdx))
                val updated = res.poll ?: return@runCatching
                val idx = groupMessages.indexOfFirst { it.id == msgId }
                if (idx >= 0) {
                    groupMessages[idx] = groupMessages[idx].copy(poll = updated)
                    msgAdapter.submit(groupMessages.toList())
                }
            }.onFailure {
                Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showGroupMsgActionsDialog(m: GroupMessageDto) {
        val g = activeGroupMeta ?: return
        val actions = mutableListOf<String>()
        if (g.isAdmin) actions.add("📌 Tepaga qadash / Uzish")
        if (m.isMine || g.isAdmin) actions.add("🗑 Xabarni o'chirish")
        if (actions.isEmpty()) return

        AlertDialog.Builder(this)
            .setTitle("@${m.username}")
            .setItems(actions.toTypedArray()) { _, which ->
                val choice = actions[which]
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        if (choice.startsWith("📌")) {
                            api.pinGroupMessage(request = GroupDeleteMessageRequest(m.id))
                            Toast.makeText(this@GroupsActivity, "Yangilandi", Toast.LENGTH_SHORT).show()
                        } else {
                            val r = api.deleteGroupMessage(request = GroupDeleteMessageRequest(m.id))
                            groupMessages.removeAll { it.id == m.id }
                            msgAdapter.submit(groupMessages.toList())
                            Toast.makeText(this@GroupsActivity, r.message ?: "O'chirildi", Toast.LENGTH_SHORT).show()
                        }
                    }.onFailure {
                        Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showJoinInviteDialog() {
        val et = EditText(this).apply { hint = "Taklif kodi (masalan: A1B2C3...)" }
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
            addView(et)
        }
        AlertDialog.Builder(this)
            .setTitle("🔑 Taklif kodi bilan kirish")
            .setView(wrap)
            .setPositiveButton("Qo'shilish") { _, _ ->
                val tok = et.text.toString().trim().uppercase()
                if (tok.isNotEmpty()) {
                    val api = RetrofitClient.getApiService(tokenManager)
                    lifecycleScope.launch {
                        runCatching {
                            val r = api.joinGroupByInvite(request = GroupJoinInviteRequest(tok))
                            Toast.makeText(this@GroupsActivity, r.message ?: "Qo'shildingiz!", Toast.LENGTH_SHORT).show()
                            openGroup(r.groupId)
                        }.onFailure {
                            Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                        }
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showCreatePollDialog() {
        if (activeGroupId <= 0) return
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
        }
        val etQ = EditText(this).apply { hint = "So'rovnoma savoli..." }
        val etOpts = EditText(this).apply {
            hint = "Variantlar (har qatordan 1 ta, min 2)"
            minLines = 3
        }
        box.addView(etQ)
        box.addView(etOpts)

        AlertDialog.Builder(this)
            .setTitle("📊 So'rovnoma yaratish")
            .setView(box)
            .setPositiveButton("Yuborish") { _, _ ->
                val q = etQ.text.toString().trim()
                val opts = etOpts.text.toString().lines().map { it.trim() }.filter { it.isNotEmpty() }
                if (q.isEmpty() || opts.size < 2) {
                    Toast.makeText(this, "Savol va kamida 2 variant kiriting", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val r = api.sendGroupPoll(request = GroupPollCreateRequest(activeGroupId, q, opts))
                        groupMessages.add(r.message)
                        lastMsgId = maxOf(lastMsgId, r.message.id)
                        msgAdapter.submit(groupMessages.toList())
                        binding.recyclerGroups.scrollToPosition(groupMessages.size - 1)
                    }.onFailure {
                        Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showGroupManageDialog(g: GroupInfo) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getGroupMembers(groupId = g.id)
                val opts = mutableListOf<String>()
                if (res.isAdmin) {
                    opts.add("📝 Nomi va tavsifini tahrirlash")
                    opts.add("🔗 Taklif kodi: ${res.inviteToken ?: "-"}")
                    opts.add("🔄 Yangi taklif kodi yaratish")
                }
                res.members.forEach { m ->
                    val tag = when (m.role) {
                        "owner" -> "👑"
                        "admin" -> "🛡"
                        else -> "👤"
                    }
                    opts.add("$tag @${m.username} (${m.role})")
                }
                AlertDialog.Builder(this@GroupsActivity)
                    .setTitle(if (res.isAdmin) "⚙ Boshqarish: ${g.name}" else "👥 A'zolar (${res.members.size})")
                    .setItems(opts.toTypedArray()) { _, idx ->
                        val choice = opts[idx]
                        when {
                            choice.startsWith("📝") -> showEditGroupInfoDialog(g)
                            choice.startsWith("🔗") && !res.inviteToken.isNullOrBlank() -> {
                                val cm = getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
                                cm.setPrimaryClip(ClipData.newPlainText("invite", res.inviteToken))
                                Toast.makeText(this@GroupsActivity, "Nusxalandi: ${res.inviteToken}", Toast.LENGTH_SHORT).show()
                            }
                            choice.startsWith("🔄") -> {
                                lifecycleScope.launch {
                                    runCatching {
                                        val rr = api.regenerateGroupInvite(request = GroupIdRequest(g.id))
                                        Toast.makeText(this@GroupsActivity, "Yangi kod: ${rr.inviteToken}", Toast.LENGTH_SHORT).show()
                                    }
                                }
                            }
                            res.isAdmin -> {
                                val baseIdx = if (res.isAdmin) 3 else 0
                                val mem = res.members.getOrNull(idx - baseIdx) ?: return@setItems
                                if (mem.role == "owner") return@setItems
                                val mOps = mutableListOf<String>()
                                if (res.isOwner) {
                                    mOps.add(if (mem.role == "admin") "Adminlikni olish (demote)" else "🛡 Admin qilish (promote)")
                                }
                                if (res.isOwner || mem.role != "admin") {
                                    mOps.add("🚫 Guruhdan chiqarish (kick)")
                                }
                                if (mOps.isEmpty()) return@setItems
                                AlertDialog.Builder(this@GroupsActivity)
                                    .setTitle("@${mem.username}")
                                    .setItems(mOps.toTypedArray()) { _, mWhich ->
                                        val act = when {
                                            mOps[mWhich].contains("demote") -> "demote"
                                            mOps[mWhich].contains("promote") -> "promote"
                                            else -> "kick"
                                        }
                                        lifecycleScope.launch {
                                            runCatching {
                                                val mr = api.manageGroupMember(
                                                    request = GroupManageMemberRequest(g.id, mem.userId, act)
                                                )
                                                Toast.makeText(this@GroupsActivity, mr.message ?: "Bajarildi", Toast.LENGTH_SHORT).show()
                                                openGroup(g.id)
                                            }.onFailure {
                                                Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                                            }
                                        }
                                    }
                                    .show()
                            }
                        }
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showEditGroupInfoDialog(g: GroupInfo) {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
        }
        val etName = EditText(this).apply { setText(g.name); hint = "Nomi" }
        val etDesc = EditText(this).apply { setText(g.description.orEmpty()); hint = "Tavsif" }
        box.addView(etName)
        box.addView(etDesc)
        AlertDialog.Builder(this)
            .setTitle("Ma'lumotlarni tahrirlash")
            .setView(box)
            .setPositiveButton("Saqlash") { _, _ ->
                val name = etName.text.toString().trim()
                val desc = etDesc.text.toString().trim()
                if (name.length < 2) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val r = api.updateGroupInfo(request = GroupUpdateInfoRequest(g.id, name, desc))
                        Toast.makeText(this@GroupsActivity, r.message ?: "Yangilandi", Toast.LENGTH_SHORT).show()
                        openGroup(g.id)
                    }.onFailure {
                        Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showCreateDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val etName = EditText(this).apply { hint = "Nomi (2-80 belgi)" }
        val etDesc = EditText(this).apply { hint = "Tavsif (ixtiyoriy)" }
        val chkChannel = CheckBox(this).apply { text = "Kanal (egasi va adminlar yozadi)" }
        box.addView(etName)
        box.addView(etDesc)
        box.addView(chkChannel)

        AlertDialog.Builder(this)
            .setTitle("Yangi guruh yoki kanal")
            .setView(box)
            .setPositiveButton("Yaratish") { _, _ ->
                val name = etName.text.toString().trim()
                val desc = etDesc.text.toString().trim()
                val kind = if (chkChannel.isChecked) "channel" else "group"
                if (name.length >= 2) {
                    val api = RetrofitClient.getApiService(tokenManager)
                    lifecycleScope.launch {
                        runCatching {
                            val res = api.createGroup(request = GroupCreateRequest(name, desc, kind))
                            openGroup(res.groupId)
                        }.onFailure {
                            Toast.makeText(this@GroupsActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                        }
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun startPolling() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                while (isActive) {
                    delay(4000)
                    if (activeGroupId > 0) {
                        runCatching {
                            val res = api.getGroupThread(activeGroupId, lastMsgId)
                            if (res.messages.isNotEmpty()) {
                                groupMessages.addAll(res.messages)
                                lastMsgId = groupMessages.lastOrNull()?.id ?: lastMsgId
                                msgAdapter.submit(groupMessages.toList())
                                binding.recyclerGroups.scrollToPosition(groupMessages.size - 1)
                            }
                        }
                    }
                }
            }
        }
    }

    private class GroupListAdapter(
        private val onClick: (GroupInfo) -> Unit
    ) : RecyclerView.Adapter<GroupListAdapter.Holder>() {

        private var items: List<GroupInfo> = emptyList()

        fun submit(list: List<GroupInfo>) {
            items = list
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder =
            Holder(ItemListCardBinding.inflate(LayoutInflater.from(parent.context), parent, false))

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemListCardBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(g: GroupInfo) {
                b.tvCardBadge.text = if (g.kind == "channel") "📢" else "👥"
                val flags = buildString {
                    if (g.isVerified) append(" ✓")
                    if (g.isFrozen) append(" 🔒")
                    if (g.isMuted) append(" 🔇")
                }
                b.tvCardTitle.text = "${g.name}$flags"
                b.tvCardSubtitle.text = g.description.orEmpty().ifBlank { if (g.kind == "channel") "Kanal" else "Guruh" }
                b.tvCardMeta.text = "${g.membersCount} a'zo • @${g.ownerUsername.orEmpty()}"
                b.root.setOnClickListener { onClick(g) }
            }
        }
    }

    private class GroupMsgAdapter(
        private val onPlayAudio: (String, String) -> Unit,
        private val onVotePoll: (Int, Int) -> Unit,
        private val onLongClickMsg: (GroupMessageDto) -> Unit
    ) : RecyclerView.Adapter<GroupMsgAdapter.Holder>() {

        private var items: List<GroupMessageDto> = emptyList()

        fun submit(list: List<GroupMessageDto>) {
            items = list
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder =
            Holder(ItemMessageBinding.inflate(LayoutInflater.from(parent.context), parent, false))

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemMessageBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(m: GroupMessageDto) {
                val params = b.msgBubble.layoutParams as LinearLayout.LayoutParams
                params.width = ViewGroup.LayoutParams.WRAP_CONTENT
                params.gravity = if (m.isMine) Gravity.END else Gravity.START
                b.msgBubble.layoutParams = params
                b.msgBubble.setBackgroundResource(
                    if (m.isMine) R.drawable.bg_bubble_mine else R.drawable.bg_bubble_other
                )
                b.tvMsgReplyQuote.visibility = View.GONE
                b.tvMsgReactions.visibility = View.GONE
                b.tvMsgSticker.visibility = View.GONE
                b.ivMsgStickerGif.visibility = View.GONE
                b.msgViewOnceBox.visibility = View.GONE
                b.msgVideoNoteCard.visibility = View.GONE
                b.msgDocBox.visibility = View.GONE
                b.tvMsgExpires.visibility = View.GONE

                b.tvMsgText.visibility = View.VISIBLE
                b.tvMsgText.text = if (m.content.isNotBlank()) "@${m.username}: ${m.content}" else "@${m.username}"
                b.tvMsgMeta.text = m.createdAt

                val poll = m.poll
                if (poll != null && poll.options.isNotEmpty()) {
                    val ctx = b.root.context
                    b.msgGameBox.visibility = View.VISIBLE
                    b.msgGameBox.removeAllViews()
                    b.msgGameBox.addView(TextView(ctx).apply {
                        text = "📊 ${poll.question}"
                        textSize = 13.5f
                        setTextColor(ContextCompat.getColor(ctx, R.color.text_primary))
                        setTypeface(typeface, android.graphics.Typeface.BOLD)
                    })
                    poll.options.forEach { opt ->
                        val pct = if (poll.totalVotes > 0) (opt.votes * 100 / poll.totalVotes) else 0
                        val picked = poll.myVote == opt.index
                        b.msgGameBox.addView(Button(ctx, null, android.R.attr.borderlessButtonStyle).apply {
                            text = "${if (picked) "✓ " else ""}${opt.text} — ${opt.votes} ($pct%)"
                            isAllCaps = false
                            gravity = Gravity.START or Gravity.CENTER_VERTICAL
                            textSize = 12.5f
                            setTextColor(ContextCompat.getColor(ctx, if (picked) R.color.brand_primary else R.color.text_primary))
                            setBackgroundResource(R.drawable.bg_chip_soft)
                            setOnClickListener { onVotePoll(m.id, opt.index) }
                        })
                    }
                    b.msgGameBox.addView(TextView(ctx).apply {
                        text = "Jami ovozlar: ${poll.totalVotes}"
                        textSize = 11f
                        setTextColor(ContextCompat.getColor(ctx, R.color.text_secondary))
                    })
                } else {
                    b.msgGameBox.visibility = View.GONE
                }

                if (!m.audioPath.isNullOrBlank()) {
                    b.btnMsgPlayAudio.visibility = View.VISIBLE
                    b.btnMsgPlayAudio.setOnClickListener { onPlayAudio(m.audioPath, m.username) }
                } else {
                    b.btnMsgPlayAudio.visibility = View.GONE
                }

                if (!m.imagePath.isNullOrBlank()) {
                    b.ivMsgImage.visibility = View.VISIBLE
                    b.ivMsgImage.load(RetrofitClient.resolveUrl(m.imagePath))
                } else {
                    b.ivMsgImage.visibility = View.GONE
                }

                b.root.setOnLongClickListener {
                    onLongClickMsg(m)
                    true
                }
            }
        }
    }
}
