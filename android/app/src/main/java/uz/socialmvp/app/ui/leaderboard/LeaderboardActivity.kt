package uz.socialmvp.app.ui.leaderboard

import android.content.Intent
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import coil.load
import coil.transform.CircleCropTransformation
import kotlinx.coroutines.launch
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.LeaderboardEntryDto
import uz.socialmvp.app.data.model.LeaderboardResponse
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityLeaderboardBinding
import uz.socialmvp.app.databinding.ItemLeaderboardRowBinding
import uz.socialmvp.app.ui.profile.ProfileActivity

class LeaderboardActivity : AppCompatActivity() {

    private lateinit var binding: ActivityLeaderboardBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: LeaderboardAdapter

    private var data: LeaderboardResponse? = null
    private var tabMode: String = "karma"

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityLeaderboardBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener { finish() }

        adapter = LeaderboardAdapter { entry ->
            startActivity(
                Intent(this, ProfileActivity::class.java)
                    .putExtra(ProfileActivity.EXTRA_USER_ID, entry.id)
            )
        }
        binding.rvLeaderboard.layoutManager = LinearLayoutManager(this)
        binding.rvLeaderboard.adapter = adapter

        binding.swipeLeaderboard.setOnRefreshListener { loadLeaderboard() }
        binding.tabLbKarma.setOnClickListener { selectTab("karma") }
        binding.tabLbPvp.setOnClickListener { selectTab("pvp") }
        binding.tabLbCreators.setOnClickListener { selectTab("creators") }

        updateTabs()
        loadLeaderboard()
    }

    private fun selectTab(tab: String) {
        tabMode = tab
        updateTabs()
        renderCurrentTab()
    }

    private fun updateTabs() {
        val white = 0xFFFFFFFF.toInt()
        val normal = ContextCompat.getColor(this, R.color.text_primary)
        listOf(
            binding.tabLbKarma to "karma",
            binding.tabLbPvp to "pvp",
            binding.tabLbCreators to "creators"
        ).forEach { (tv, code) ->
            val active = (tabMode == code)
            tv.setBackgroundResource(if (active) R.drawable.bg_pill_blue else R.drawable.bg_chip_soft)
            tv.setTextColor(if (active) white else normal)
        }
    }

    private fun loadLeaderboard() {
        if (!binding.swipeLeaderboard.isRefreshing) {
            binding.progressLeaderboard.visibility = View.VISIBLE
        }
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                data = api.getLeaderboard()
                renderCurrentTab()
            }.onFailure { err ->
                Toast.makeText(this@LeaderboardActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
            }
            binding.progressLeaderboard.visibility = View.GONE
            binding.swipeLeaderboard.isRefreshing = false
        }
    }

    private fun renderCurrentTab() {
        val d = data
        val rows = when (tabMode) {
            "pvp" -> d?.topPvp ?: emptyList()
            "creators" -> d?.topCreators ?: emptyList()
            else -> d?.topKarma ?: emptyList()
        }
        adapter.submitList(rows, tabMode)
        binding.tvLeaderboardEmpty.visibility = if (rows.isEmpty()) View.VISIBLE else View.GONE
    }

    private class LeaderboardAdapter(
        private val onClick: (LeaderboardEntryDto) -> Unit
    ) : RecyclerView.Adapter<LeaderboardAdapter.VH>() {

        private var items: List<LeaderboardEntryDto> = emptyList()
        private var mode: String = "karma"

        fun submitList(list: List<LeaderboardEntryDto>, tabMode: String) {
            items = list
            mode = tabMode
            notifyDataSetChanged()
        }

        class VH(val binding: ItemLeaderboardRowBinding) : RecyclerView.ViewHolder(binding.root)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): VH =
            VH(ItemLeaderboardRowBinding.inflate(LayoutInflater.from(parent.context), parent, false))

        override fun getItemCount(): Int = items.size

        override fun onBindViewHolder(holder: VH, position: Int) {
            val e = items[position]
            val b = holder.binding
            val rank = position + 1
            b.tvLbRank.text = when (rank) {
                1 -> "🥇"
                2 -> "🥈"
                3 -> "🥉"
                else -> "#$rank"
            }
            b.tvLbUsername.text = "@${e.username}"
            b.tvLbSubtitle.text = when (mode) {
                "pvp" -> "${e.pvpWins} g'alaba • ${e.totalScore} ball"
                "creators" -> "Donat va sovg'alar tushumi"
                else -> "${e.level.ifBlank { "Faol" }} • ${e.streakDays} kun streak • ${e.postsCount} post"
            }
            b.tvLbMetric.text = when (mode) {
                "pvp" -> "⚔️ ${e.pvpWins}"
                "creators" -> "${e.totalEarnedUzs} so'm"
                else -> "✨ ${e.karmaPoints}"
            }

            if (!e.avatarPath.isNullOrBlank()) {
                b.ivLbAvatar.load(RetrofitClient.resolveUrl(e.avatarPath)) {
                    transformations(CircleCropTransformation())
                    placeholder(R.drawable.ic_avatar_default)
                    error(R.drawable.ic_avatar_default)
                }
            } else {
                b.ivLbAvatar.setImageResource(R.drawable.ic_avatar_default)
            }
            b.root.setOnClickListener { onClick(e) }
        }
    }
}
