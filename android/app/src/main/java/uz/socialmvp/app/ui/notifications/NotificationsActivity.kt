package uz.socialmvp.app.ui.notifications

import android.content.Intent
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.CheckBox
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import kotlinx.coroutines.launch
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.MarkReadRequest
import uz.socialmvp.app.data.model.NotificationItem
import uz.socialmvp.app.data.model.NotificationPrefsDto
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityNotificationsBinding
import uz.socialmvp.app.databinding.ItemNotificationBinding
import uz.socialmvp.app.ui.common.GlobalAudioManager
import uz.socialmvp.app.ui.detail.PostDetailActivity
import uz.socialmvp.app.ui.profile.ProfileActivity

class NotificationsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityNotificationsBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: NotifAdapter

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityNotificationsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener { finish() }

        adapter = NotifAdapter { item -> handleNotificationClick(item) }
        binding.recyclerNotifications.layoutManager = LinearLayoutManager(this)
        binding.recyclerNotifications.adapter = adapter

        binding.btnMarkAllRead.setOnClickListener { markAllRead() }
        binding.btnNotifSettings.setOnClickListener { showNotifPrefsDialog() }
        loadNotifications()
    }

    override fun onResume() {
        super.onResume()
        GlobalAudioManager.attachMiniBar(this, bottomMarginDp = 16)
    }

    private fun showNotifPrefsDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getNotificationPrefs()
                val p = res.prefs
                val box = LinearLayout(this@NotificationsActivity).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(44, 16, 44, 8)
                }
                val cbDnd = CheckBox(this@NotificationsActivity).apply {
                    text = "🔕 Bezovta qilmaslik (DND)"
                    isChecked = p.dnd
                }
                val cbMsg = CheckBox(this@NotificationsActivity).apply {
                    text = "✉️ Shaxsiy xabarlar"
                    isChecked = p.messages
                }
                val cbLikes = CheckBox(this@NotificationsActivity).apply {
                    text = "❤️ Layklar"
                    isChecked = p.likes
                }
                val cbComments = CheckBox(this@NotificationsActivity).apply {
                    text = "💬 Izohlar va @mention"
                    isChecked = p.comments
                }
                val cbFollows = CheckBox(this@NotificationsActivity).apply {
                    text = "👥 Obunachilar"
                    isChecked = p.follows
                }
                val cbLive = CheckBox(this@NotificationsActivity).apply {
                    text = "📺 Jonli efirlar"
                    isChecked = p.live
                }
                val cbMarket = CheckBox(this@NotificationsActivity).apply {
                    text = "🛍 Donat va Bozor"
                    isChecked = p.market
                }
                val tvSummary = TextView(this@NotificationsActivity).apply {
                    text = "\nOvozsiz suhbatlar: ${res.mutedChats} • Guruhlar: ${res.mutedGroups}"
                    textSize = 12f
                }
                listOf(cbDnd, cbMsg, cbLikes, cbComments, cbFollows, cbLive, cbMarket, tvSummary).forEach {
                    box.addView(it)
                }

                AlertDialog.Builder(this@NotificationsActivity)
                    .setTitle("🔔 Bildirishnoma sozlamalari")
                    .setView(box)
                    .setPositiveButton("Saqlash") { _, _ ->
                        lifecycleScope.launch {
                            runCatching {
                                api.saveNotificationPrefs(
                                    request = NotificationPrefsDto(
                                        likes = cbLikes.isChecked,
                                        comments = cbComments.isChecked,
                                        follows = cbFollows.isChecked,
                                        messages = cbMsg.isChecked,
                                        live = cbLive.isChecked,
                                        market = cbMarket.isChecked,
                                        dnd = cbDnd.isChecked
                                    )
                                )
                            }.onSuccess { r ->
                                Toast.makeText(this@NotificationsActivity, r.message ?: "Saqlandi!", Toast.LENGTH_SHORT).show()
                            }.onFailure { err ->
                                Toast.makeText(this@NotificationsActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                    .setNegativeButton("Bekor", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@NotificationsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun loadNotifications() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.getNotifications(limit = 30, offset = 0)
                adapter.submit(res.notifications)
                binding.tvNotifEmpty.visibility = if (res.notifications.isEmpty()) View.VISIBLE else View.GONE
            } catch (e: Exception) {
                Toast.makeText(this@NotificationsActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun markAllRead() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                api.markNotificationsRead(request = MarkReadRequest(null))
                loadNotifications()
            } catch (_: Exception) {
            }
        }
    }

    private fun handleNotificationClick(item: NotificationItem) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            if (!item.isRead) {
                runCatching { api.markNotificationsRead(request = MarkReadRequest(item.id)) }
            }
            if (item.type == "follow") {
                startActivity(
                    Intent(this@NotificationsActivity, ProfileActivity::class.java)
                        .putExtra(ProfileActivity.EXTRA_USER_ID, item.actorId)
                )
            } else if (item.postId != null) {
                startActivity(
                    Intent(this@NotificationsActivity, PostDetailActivity::class.java)
                        .putExtra(PostDetailActivity.EXTRA_POST_ID, item.postId)
                )
            }
        }
    }

    private class NotifAdapter(
        private val onClick: (NotificationItem) -> Unit
    ) : RecyclerView.Adapter<NotifAdapter.Holder>() {

        private var items: List<NotificationItem> = emptyList()

        fun submit(list: List<NotificationItem>) {
            items = list
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
            val b = ItemNotificationBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return Holder(b)
        }

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])

        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemNotificationBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(item: NotificationItem) {
                val msg = when (item.type) {
                    "like" -> "@${item.actorUsername} postingizga layk bosdi"
                    "comment" -> "@${item.actorUsername} postingizga izoh yozdi"
                    "donate" -> "@${item.actorUsername} postingizga donat yubordi"
                    "gift" -> "@${item.actorUsername} jonli efirda sovg'a yubordi"
                    "system" -> "🛡 Administrator rasmiy xabari"
                    else -> "@${item.actorUsername} sizga obuna bo'ldi"
                }
                b.tvNotifText.text = msg
                b.tvNotifDate.text = item.createdAt
                b.root.alpha = if (item.isRead) 0.65f else 1.0f
                b.root.setOnClickListener { onClick(item) }
            }
        }
    }
}
