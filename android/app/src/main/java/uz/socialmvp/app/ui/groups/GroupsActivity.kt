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
import uz.socialmvp.app.data.model.GroupAddMemberRequest
import uz.socialmvp.app.data.model.GroupCreateRequest
import uz.socialmvp.app.data.model.GroupDeleteMessageRequest
import uz.socialmvp.app.data.model.GroupEditMessageRequest
import uz.socialmvp.app.data.model.GroupIdRequest
import uz.socialmvp.app.data.model.GroupInfo
import uz.socialmvp.app.data.model.GroupJoinInviteRequest
import uz.socialmvp.app.data.model.GroupManageMemberRequest
import uz.socialmvp.app.data.model.GroupMessageDto
import uz.socialmvp.app.data.model.GroupPollCreateRequest
import uz.socialmvp.app.data.model.GroupReactRequest
import uz.socialmvp.app.data.model.GroupReviewJoinRequest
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
        binding.btnGroupRules.visibility = View.GONE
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
                    if (g.isPrivate) append(" 🔐")
                    if (g.isFrozen) append(" 🔒")
                }
                binding.tvGroupTitle.text = "$icon ${g.name}$badges"
                val descStr = buildString {
                    if (g.isFrozen) append("🔒 Platforma administratori tomonidan vaqtincha muzlatilgan")
                    else {
                        if (g.slowModeSec > 0) append("⏱ Slow ${g.slowModeSec}s • ")
                        append(g.description.orEmpty())
                    }
                }
                binding.tvGroupDesc.text = descStr
                binding.tvGroupDesc.visibility = if (descStr.isBlank()) View.GONE else View.VISIBLE

                if (!g.rulesText.isNullOrBlank()) {
                    binding.btnGroupRules.visibility = View.VISIBLE
                    binding.btnGroupRules.setOnClickListener {
                        AlertDialog.Builder(this@GroupsActivity)
                            .setTitle("📜 ${g.name} — Qoidalar")
                            .setMessage(g.rulesText)
                            .setPositiveButton("Yopish", null)
                            .show()
                    }
                } else {
                    binding.btnGroupRules.visibility = View.GONE
                }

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

                if (g.isOwner || g.isBannedMe) {
                    binding.btnJoinLeaveGroup.visibility = View.GONE
                } else {
                    binding.btnJoinLeaveGroup.visibility = View.VISIBLE
                    binding.btnJoinLeaveGroup.text = when {
                        g.isMember -> "Chiqish"
                        g.myJoinPending -> "⏳ Kutilmoqda"
                        g.isPrivate -> "🔐 So'rov"
                        else -> "Qo'shilish"
                    }
                    binding.btnJoinLeaveGroup.setOnClickListener {
                        lifecycleScope.launch {
                            runCatching {
                                val jr = api.toggleJoinGroup(request = GroupIdRequest(gid))
                                jr.message?.let { Toast.makeText(this@GroupsActivity, it, Toast.LENGTH_SHORT).show() }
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
                Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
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
        val actions = mutableListOf("❤️ Reaksiya qo'yish", "👍 Layk bosish", "🔥 Olov")
        if (m.content.isNotBlank() && (m.isMine || g.isAdmin)) actions.add("✏ Tahrirlash")
        if (g.isAdmin) actions.add("📌 Tepaga qadash / Uzish")
        if (m.isMine || g.isAdmin) actions.add("🗑 Xabarni o'chirish")

        AlertDialog.Builder(this)
            .setTitle("@${m.username}")
            .setItems(actions.toTypedArray()) { _, which ->
                val choice = actions[which]
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        when {
                            choice.startsWith("❤️") || choice.startsWith("👍") || choice.startsWith("🔥") -> {
                                val emoji = choice.substringBefore(" ")
                                val rr = api.reactGroupMessage(request = GroupReactRequest(m.id, emoji))
                                val idx = groupMessages.indexOfFirst { it.id == m.id }
                                if (idx >= 0) {
                                    groupMessages[idx] = groupMessages[idx].copy(reactions = rr.reactions, myReaction = rr.myReaction)
                                    msgAdapter.submit(groupMessages.toList())
                                }
                            }
                            choice.startsWith("✏") -> showEditMessageDialog(m)
                            choice.startsWith("📌") -> {
                                api.pinGroupMessage(request = GroupDeleteMessageRequest(m.id))
                                Toast.makeText(this@GroupsActivity, "Qadash yangilandi", Toast.LENGTH_SHORT).show()
                            }
                            else -> {
                                val r = api.deleteGroupMessage(request = GroupDeleteMessageRequest(m.id))
                                groupMessages.removeAll { it.id == m.id }
                                msgAdapter.submit(groupMessages.toList())
                                Toast.makeText(this@GroupsActivity, r.message ?: "O'chirildi", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }.onFailure {
                        Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showEditMessageDialog(m: GroupMessageDto) {
        val et = EditText(this).apply { setText(m.content) }
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
            addView(et)
        }
        AlertDialog.Builder(this)
            .setTitle("✏ Xabarni tahrirlash")
            .setView(wrap)
            .setPositiveButton("Saqlash") { _, _ ->
                val next = et.text.toString().trim()
                if (next.isEmpty()) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val r = api.editGroupMessage(request = GroupEditMessageRequest(m.id, next))
                        val idx = groupMessages.indexOfFirst { it.id == m.id }
                        if (idx >= 0) {
                            groupMessages[idx] = groupMessages[idx].copy(content = next, isEdited = true)
                            msgAdapter.submit(groupMessages.toList())
                        }
                        Toast.makeText(this@GroupsActivity, r.message ?: "Tahrirlandi", Toast.LENGTH_SHORT).show()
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
                val fullGroup = res.group ?: g
                val opts = mutableListOf<String>()
                if (res.isAdmin) {
                    opts.add("📝 Sozlamalar (Yopiq, Slow Mode, Qoidalar)")
                    opts.add("➕ @username bilan a'zo qo'shish")
                    opts.add("📩 Qo'shilish so'rovlari (${res.pendingRequestsCount})")
                    opts.add("🚫 Bloklanganlar ro'yxati (${res.bansCount})")
                    opts.add("📊 Statistika va TOP a'zolar")
                    opts.add("🛡 Admin Harakatlari Jurnali")
                    opts.add("🔗 Taklif kodini nusxalash: ${res.inviteToken ?: "-"}")
                    opts.add("🔄 Yangi taklif kodi yaratish")
                }
                val adminHeaderCount = opts.size
                res.members.forEach { m ->
                    val tag = when (m.role) {
                        "owner" -> "👑"
                        "admin" -> "🛡"
                        else -> "👤"
                    }
                    val muteTag = if (!m.mutedUntil.isNullOrBlank()) " 🔇" else ""
                    opts.add("$tag @${m.username} (${m.role})$muteTag")
                }

                AlertDialog.Builder(this@GroupsActivity)
                    .setTitle(if (res.isAdmin) "⚙ Admin Paneli: ${fullGroup.name}" else "👥 A'zolar (${res.members.size})")
                    .setItems(opts.toTypedArray()) { _, idx ->
                        if (res.isAdmin && idx < adminHeaderCount) {
                            when (idx) {
                                0 -> showEditGroupInfoDialog(fullGroup, res.isOwner)
                                1 -> showAddMemberDialog(fullGroup.id)
                                2 -> showJoinRequestsDialog(fullGroup.id)
                                3 -> showBansListDialog(fullGroup.id)
                                4 -> showGroupStatsDialog(fullGroup.id, logsOnly = false)
                                5 -> showGroupStatsDialog(fullGroup.id, logsOnly = true)
                                6 -> if (!res.inviteToken.isNullOrBlank()) {
                                    val cm = getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
                                    cm.setPrimaryClip(ClipData.newPlainText("invite", res.inviteToken))
                                    Toast.makeText(this@GroupsActivity, "Nusxalandi: ${res.inviteToken}", Toast.LENGTH_SHORT).show()
                                }
                                7 -> lifecycleScope.launch {
                                    runCatching {
                                        val rr = api.regenerateGroupInvite(request = GroupIdRequest(fullGroup.id))
                                        Toast.makeText(this@GroupsActivity, "Yangi kod: ${rr.inviteToken}", Toast.LENGTH_SHORT).show()
                                    }
                                }
                            }
                            return@setItems
                        }
                        if (!res.isAdmin) return@setItems
                        val mem = res.members.getOrNull(idx - adminHeaderCount) ?: return@setItems
                        if (mem.role == "owner") return@setItems

                        val mOps = mutableListOf<String>()
                        if (res.isOwner) {
                            mOps.add(if (mem.role == "admin") "Adminlikni olish (demote)" else "🛡 Admin qilish (promote)")
                            mOps.add("👑 Egalikni topshirish")
                        }
                        if (res.isOwner || mem.role != "admin") {
                            mOps.add(if (!mem.mutedUntil.isNullOrBlank()) "🔊 Yozish cheklovini ochish" else "🔇 1 soat yozishdan cheklash")
                            mOps.add("Chiqarish (kick)")
                            mOps.add("🚫 Bloklash (ban)")
                        }
                        if (mOps.isEmpty()) return@setItems

                        AlertDialog.Builder(this@GroupsActivity)
                            .setTitle("@${mem.username} boshqaruvi")
                            .setItems(mOps.toTypedArray()) { _, mWhich ->
                                val chosen = mOps[mWhich]
                                val op = when {
                                    chosen.contains("demote") -> "demote"
                                    chosen.contains("promote") -> "promote"
                                    chosen.contains("Egalikni") -> "transfer_owner"
                                    chosen.contains("ochish") -> "unmute"
                                    chosen.contains("cheklash") -> "mute"
                                    chosen.contains("kick") -> "kick"
                                    else -> "ban"
                                }
                                lifecycleScope.launch {
                                    runCatching {
                                        val mr = api.manageGroupMember(
                                            request = GroupManageMemberRequest(fullGroup.id, mem.userId, op, durationMinutes = 60)
                                        )
                                        Toast.makeText(this@GroupsActivity, mr.message ?: "Bajarildi", Toast.LENGTH_SHORT).show()
                                        openGroup(fullGroup.id)
                                    }.onFailure {
                                        Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                                    }
                                }
                            }
                            .show()
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showAddMemberDialog(gid: Int) {
        val et = EditText(this).apply { hint = "@username kiriting..." }
        val wrap = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(44, 16, 44, 8); addView(et) }
        AlertDialog.Builder(this)
            .setTitle("➕ A'zo qo'shish")
            .setView(wrap)
            .setPositiveButton("Qo'shish") { _, _ ->
                val uname = et.text.toString().trim().removePrefix("@")
                if (uname.isNotEmpty()) {
                    lifecycleScope.launch {
                        runCatching {
                            val r = RetrofitClient.getApiService(tokenManager).addGroupMemberByUsername(request = GroupAddMemberRequest(gid, uname))
                            Toast.makeText(this@GroupsActivity, r.message ?: "Qo'shildi", Toast.LENGTH_SHORT).show()
                            openGroup(gid)
                        }.onFailure {
                            Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                        }
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showJoinRequestsDialog(gid: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getGroupJoinRequests(groupId = gid)
                if (res.requests.isEmpty()) {
                    Toast.makeText(this@GroupsActivity, "Kutilayotgan so'rovlar yo'q", Toast.LENGTH_SHORT).show()
                    return@runCatching
                }
                val rows = res.requests.map { "@${it.username} (${it.createdAt})" }.toTypedArray()
                AlertDialog.Builder(this@GroupsActivity)
                    .setTitle("📩 Qo'shilish so'rovlari")
                    .setItems(rows) { _, idx ->
                        val rq = res.requests[idx]
                        AlertDialog.Builder(this@GroupsActivity)
                            .setTitle("@${rq.username}")
                            .setPositiveButton("✓ Qabul qilish") { _, _ ->
                                lifecycleScope.launch {
                                    runCatching {
                                        val r = api.reviewGroupJoinRequest(request = GroupReviewJoinRequest(gid, rq.userId, "approve"))
                                        Toast.makeText(this@GroupsActivity, r.message ?: "Qabul qilindi", Toast.LENGTH_SHORT).show()
                                        openGroup(gid)
                                    }
                                }
                            }
                            .setNegativeButton("× Rad etish") { _, _ ->
                                lifecycleScope.launch {
                                    runCatching {
                                        val r = api.reviewGroupJoinRequest(request = GroupReviewJoinRequest(gid, rq.userId, "reject"))
                                        Toast.makeText(this@GroupsActivity, r.message ?: "Rad etildi", Toast.LENGTH_SHORT).show()
                                    }
                                }
                            }
                            .show()
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }
        }
    }

    private fun showBansListDialog(gid: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getGroupBans(groupId = gid)
                if (res.bans.isEmpty()) {
                    Toast.makeText(this@GroupsActivity, "Bloklanganlar yo'q", Toast.LENGTH_SHORT).show()
                    return@runCatching
                }
                val rows = res.bans.map { "🚫 @${it.username} (ochish uchun bosing)" }.toTypedArray()
                AlertDialog.Builder(this@GroupsActivity)
                    .setTitle("🚫 Bloklangan foydalanuvchilar")
                    .setItems(rows) { _, idx ->
                        val b = res.bans[idx]
                        lifecycleScope.launch {
                            runCatching {
                                val r = api.manageGroupMember(request = GroupManageMemberRequest(gid, b.userId, "unban"))
                                Toast.makeText(this@GroupsActivity, r.message ?: "Blokdan chiqarildi", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }
        }
    }

    private fun showGroupStatsDialog(gid: Int, logsOnly: Boolean) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getGroupStats(groupId = gid)
                if (logsOnly) {
                    val txt = if (res.logs.isEmpty()) "Jurnal bo'sh" else res.logs.joinToString("\n\n") { l ->
                        "@${l.actorUsername} -> ${l.actionType}${l.targetUsername?.let { " @$it" }.orEmpty()}${l.details?.let { " • $it" }.orEmpty()}\n${l.createdAt}"
                    }
                    AlertDialog.Builder(this@GroupsActivity)
                        .setTitle("🛡 Admin Harakatlari Jurnali")
                        .setMessage(txt)
                        .setPositiveButton("Yopish", null)
                        .show()
                } else {
                    val s = res.stats
                    val tops = res.topMembers.joinToString("\n") { "🏆 @${it.username}: ${it.msgCount} xabar" }
                    val summary = "👥 A'zolar: ${s.membersCount} (Adminlar: ${s.adminsCount})\n" +
                        "💬 Xabarlar: ${s.messagesCount} (7 kun: ${s.messages7d})\n" +
                        "👁 Ko'rishlar: ${s.totalViews} • 📊 So'rovnomalar: ${s.pollsCount}\n" +
                        "📩 So'rovlar: ${s.pendingRequestsCount} • 🚫 Bloklar: ${s.bansCount}\n\n$tops"
                    AlertDialog.Builder(this@GroupsActivity)
                        .setTitle("📊 Guruh/Kanal Statistikasi")
                        .setMessage(summary)
                        .setPositiveButton("Yopish", null)
                        .show()
                }
            }.onFailure {
                Toast.makeText(this@GroupsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showEditGroupInfoDialog(g: GroupInfo, isOwner: Boolean) {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
        }
        val etName = EditText(this).apply { setText(g.name); hint = "Nomi" }
        val etDesc = EditText(this).apply { setText(g.description.orEmpty()); hint = "Tavsif" }
        val etSlow = EditText(this).apply {
            hint = "⏱ Slow Mode (soniya, masalan: 0, 15, 60)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
            setText(g.slowModeSec.toString())
        }
        val etRules = EditText(this).apply { setText(g.rulesText.orEmpty()); hint = "📜 Qoidalar"; minLines = 2 }
        val etBanWords = EditText(this).apply { setText(g.bannedWords.orEmpty()); hint = "🚫 Taqiqlangan so'zlar (vergul bilan)" }
        val chkPriv = CheckBox(this).apply { text = "🔐 Yopiq (admin tasdiqlaydi)"; isChecked = g.isPrivate }
        val chkChannel = CheckBox(this).apply { text = "📢 Kanal rejimi"; isChecked = g.kind == "channel"; isEnabled = isOwner }
        listOf(etName, etDesc, etSlow, etRules, etBanWords, chkPriv, chkChannel).forEach { box.addView(it) }

        AlertDialog.Builder(this)
            .setTitle("📝 Sozlamalarni tahrirlash")
            .setView(box)
            .setPositiveButton("Saqlash") { _, _ ->
                val name = etName.text.toString().trim()
                if (name.length < 2) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val r = api.updateGroupInfo(
                            request = GroupUpdateInfoRequest(
                                groupId = g.id,
                                name = name,
                                description = etDesc.text.toString().trim(),
                                kind = if (isOwner) (if (chkChannel.isChecked) "channel" else "group") else null,
                                isPrivate = chkPriv.isChecked,
                                slowModeSec = etSlow.text.toString().toIntOrNull() ?: 0,
                                rulesText = etRules.text.toString().trim(),
                                bannedWords = etBanWords.text.toString().trim()
                            )
                        )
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
        val chkChannel = CheckBox(this).apply { text = "📢 Kanal (egasi va adminlar yozadi)" }
        val chkPrivate = CheckBox(this).apply { text = "🔐 Yopiq (qo'shilish tasdiq bilan)" }
        val etSlow = EditText(this).apply {
            hint = "⏱ Slow Mode (soniya, 0 = o'chiq)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
            setText("0")
        }
        listOf(etName, etDesc, chkChannel, chkPrivate, etSlow).forEach { box.addView(it) }

        AlertDialog.Builder(this)
            .setTitle("Yangi guruh yoki kanal")
            .setView(box)
            .setPositiveButton("Yaratish") { _, _ ->
                val name = etName.text.toString().trim()
                val desc = etDesc.text.toString().trim()
                val kind = if (chkChannel.isChecked) "channel" else "group"
                val slow = etSlow.text.toString().toIntOrNull() ?: 0
                if (name.length >= 2) {
                    val api = RetrofitClient.getApiService(tokenManager)
                    lifecycleScope.launch {
                        runCatching {
                            val res = api.createGroup(request = GroupCreateRequest(name, desc, kind, chkPrivate.isChecked, slow))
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
                    if (g.isPrivate) append(" 🔐")
                    if (g.isFrozen) append(" 🔒")
                    if (g.isMuted) append(" 🔇")
                }
                b.tvCardTitle.text = "${g.name}$flags"
                b.tvCardSubtitle.text = g.description.orEmpty().ifBlank { if (g.kind == "channel") "Kanal" else "Guruh" }
                val reqBadge = if (g.pendingRequestsCount > 0) " • 📩 ${g.pendingRequestsCount}" else ""
                val slowBadge = if (g.slowModeSec > 0) " • ⏱ ${g.slowModeSec}s" else ""
                b.tvCardMeta.text = "${g.membersCount} a'zo$reqBadge$slowBadge • @${g.ownerUsername.orEmpty()}"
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
                b.tvMsgSticker.visibility = View.GONE
                b.ivMsgStickerGif.visibility = View.GONE
                b.msgViewOnceBox.visibility = View.GONE
                b.msgVideoNoteCard.visibility = View.GONE
                b.msgDocBox.visibility = View.GONE
                b.tvMsgExpires.visibility = View.GONE

                b.tvMsgText.visibility = View.VISIBLE
                b.tvMsgText.text = if (m.content.isNotBlank()) "@${m.username}: ${m.content}" else "@${m.username}"
                b.tvMsgMeta.text = "${m.createdAt}${if (m.isEdited) " (tahr.)" else ""} • 👁 ${m.viewsCount}"

                if (m.reactions.isNotEmpty()) {
                    b.tvMsgReactions.visibility = View.VISIBLE
                    b.tvMsgReactions.text = m.reactions.joinToString("  ") { "${it.emoji} ${it.count}" }
                } else {
                    b.tvMsgReactions.visibility = View.GONE
                }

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
