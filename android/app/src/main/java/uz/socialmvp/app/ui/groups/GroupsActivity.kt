package uz.socialmvp.app.ui.groups

import android.os.Bundle
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.CheckBox
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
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
import uz.socialmvp.app.data.model.GroupIdRequest
import uz.socialmvp.app.data.model.GroupInfo
import uz.socialmvp.app.data.model.GroupMessageDto
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityGroupsBinding
import uz.socialmvp.app.databinding.ItemListCardBinding
import uz.socialmvp.app.databinding.ItemMessageBinding

class GroupsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityGroupsBinding
    private lateinit var tokenManager: TokenManager

    private var activeGroupId = 0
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
        msgAdapter = GroupMsgAdapter()

        binding.recyclerGroups.layoutManager = LinearLayoutManager(this)

        binding.btnBack.setOnClickListener {
            if (activeGroupId > 0) {
                activeGroupId = 0
                showGroupsList()
            } else {
                finish()
            }
        }

        binding.btnNewGroup.setOnClickListener { showCreateDialog() }
        binding.btnSendGroupMsg.setOnClickListener { sendMessage() }

        showGroupsList()
        startPolling()
    }

    private fun showGroupsList() {
        binding.tvGroupTitle.text = "Guruhlar va Kanallar"
        binding.tvGroupDesc.visibility = View.GONE
        binding.btnNewGroup.visibility = View.VISIBLE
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
        binding.btnNewGroup.visibility = View.GONE
        binding.recyclerGroups.adapter = msgAdapter

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getGroupThread(gid, 0)
                val g = res.group
                val icon = if (g.kind == "channel") "📢" else "👥"
                binding.tvGroupTitle.text = "$icon ${g.name}"
                binding.tvGroupDesc.text = g.description.orEmpty()
                binding.tvGroupDesc.visibility = if (g.description.isNullOrBlank()) View.GONE else View.VISIBLE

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
                Toast.makeText(this@GroupsActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            } finally {
                binding.btnSendGroupMsg.isEnabled = true
            }
        }
    }

    private fun showCreateDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val etName = EditText(this).apply { hint = "Nomi (2-80 belgi)" }
        val etDesc = EditText(this).apply { hint = "Tavsif (ixtiyoriy)" }
        val chkChannel = CheckBox(this).apply { text = "Kanal (faqat egasi yozadi)" }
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
                b.tvCardTitle.text = g.name
                b.tvCardSubtitle.text = g.description.orEmpty().ifBlank { if (g.kind == "channel") "Kanal" else "Guruh" }
                b.tvCardMeta.text = "${g.membersCount} a'zo • @${g.ownerUsername.orEmpty()}"
                b.root.setOnClickListener { onClick(g) }
            }
        }
    }

    private class GroupMsgAdapter : RecyclerView.Adapter<GroupMsgAdapter.Holder>() {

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
                b.btnMsgPlayAudio.visibility = View.GONE
                b.tvMsgReactions.visibility = View.GONE
                b.tvMsgSticker.visibility = View.GONE
                b.tvMsgExpires.visibility = View.GONE

                b.tvMsgText.visibility = View.VISIBLE
                b.tvMsgText.text = "@${m.username}: ${m.content}"
                b.tvMsgMeta.text = m.createdAt
                if (!m.imagePath.isNullOrBlank()) {
                    b.ivMsgImage.visibility = View.VISIBLE
                    b.ivMsgImage.load(RetrofitClient.resolveUrl(m.imagePath))
                } else {
                    b.ivMsgImage.visibility = View.GONE
                }
            }
        }
    }
}
