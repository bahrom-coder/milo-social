package uz.socialmvp.app.ui.clubs

import android.content.Intent
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import kotlinx.coroutines.launch
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.RequestBody.Companion.toRequestBody
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.ClubDto
import uz.socialmvp.app.data.model.CreateClubRequest
import uz.socialmvp.app.data.model.JoinClubRequest
import uz.socialmvp.app.data.model.LikeRequest
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityClubsBinding
import uz.socialmvp.app.databinding.ItemListCardBinding
import uz.socialmvp.app.ui.detail.PostDetailActivity
import uz.socialmvp.app.ui.feed.PostAdapter
import uz.socialmvp.app.ui.profile.ProfileActivity

class ClubsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityClubsBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var clubAdapter: ClubAdapter
    private lateinit var postAdapter: PostAdapter
    private var activeClub: ClubDto? = null
    private var clubPosts = mutableListOf<Post>()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityClubsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener {
            if (activeClub != null) {
                activeClub = null
                binding.clubDetailLayout.visibility = View.GONE
                binding.clubsListLayout.visibility = View.VISIBLE
                loadClubs()
            } else {
                finish()
            }
        }

        clubAdapter = ClubAdapter { club -> openClub(club) }
        binding.recyclerClubs.layoutManager = LinearLayoutManager(this)
        binding.recyclerClubs.adapter = clubAdapter

        postAdapter = PostAdapter(
            onLikeClick = { p -> toggleClubLike(p.id) },
            onCommentClick = { p ->
                startActivity(Intent(this, PostDetailActivity::class.java).putExtra(PostDetailActivity.EXTRA_POST_ID, p.id))
            },
            onAuthorClick = { p ->
                startActivity(Intent(this, ProfileActivity::class.java).putExtra(ProfileActivity.EXTRA_USER_ID, p.userId))
            }
        )
        binding.recyclerClubPosts.layoutManager = LinearLayoutManager(this)
        binding.recyclerClubPosts.adapter = postAdapter

        binding.btnCreateClub.setOnClickListener { showCreateClubDialog() }
        binding.btnClubJoin.setOnClickListener { toggleJoinActiveClub() }
        binding.btnClubPostSend.setOnClickListener { sendClubPost() }

        loadClubs()
    }

    private fun loadClubs() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getClubs()
                clubAdapter.submit(res.clubs)
            }.onFailure {
                Toast.makeText(this@ClubsActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun openClub(club: ClubDto) {
        activeClub = club
        binding.clubsListLayout.visibility = View.GONE
        binding.clubDetailLayout.visibility = View.VISIBLE
        binding.tvClubTitle.text = "${club.iconEmoji} ${club.name}"
        binding.tvClubMeta.text = "${club.membersCount} a'zo • #${club.category}\n${club.description}"
        binding.btnClubJoin.text = if (club.isMember) "A'zosiz ✓" else "+ Qo'shilish"
        binding.clubComposerRow.visibility = if (club.isMember) View.VISIBLE else View.GONE
        loadClubPosts(club.id)
    }

    private fun loadClubPosts(clubId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getPosts(feed = "all", communityId = clubId, limit = 20, offset = 0)
                clubPosts = res.posts.toMutableList()
                postAdapter.submitList(clubPosts.toList())
            }
        }
    }

    private fun toggleJoinActiveClub() {
        val c = activeClub ?: return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.toggleJoinClub(request = JoinClubRequest(c.id))
                activeClub = c.copy(isMember = res.joined, membersCount = res.membersCount)
                openClub(activeClub!!)
            }.onFailure {
                Toast.makeText(this@ClubsActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun sendClubPost() {
        val c = activeClub ?: return
        val text = binding.etClubPost.text?.toString()?.trim().orEmpty()
        if (text.isEmpty()) return
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.createPost(
                    content = text.toRequestBody("text/plain".toMediaType()),
                    communityId = c.id.toString().toRequestBody("text/plain".toMediaType())
                )
                binding.etClubPost.text?.clear()
                clubPosts.add(0, res.post)
                postAdapter.submitList(clubPosts.toList())
            }.onFailure {
                Toast.makeText(this@ClubsActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun toggleClubLike(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.toggleLike(LikeRequest(postId))
                clubPosts = clubPosts.map {
                    if (it.id == postId) it.copy(isLiked = res.liked, likesCount = res.likesCount) else it
                }.toMutableList()
                postAdapter.submitList(clubPosts.toList())
            }
        }
    }

    private fun showCreateClubDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 20, 44, 10)
        }
        val etName = EditText(this).apply { hint = "Klub nomi" }
        val etDesc = EditText(this).apply { hint = "Tavsif (ixtiyoriy)" }
        box.addView(etName)
        box.addView(etDesc)
        AlertDialog.Builder(this)
            .setTitle("Yangi Qiziqish Klubi")
            .setView(box)
            .setPositiveButton("Yaratish") { _, _ ->
                val name = etName.text.toString().trim()
                if (name.length < 3) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val r = api.createClub(request = CreateClubRequest(name, etDesc.text.toString().trim()))
                        Toast.makeText(this@ClubsActivity, r.message ?: "Yaratildi", Toast.LENGTH_SHORT).show()
                        loadClubs()
                    }.onFailure {
                        Toast.makeText(this@ClubsActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private class ClubAdapter(
        private val onClick: (ClubDto) -> Unit
    ) : RecyclerView.Adapter<ClubAdapter.Holder>() {
        private var items = listOf<ClubDto>()
        fun submit(list: List<ClubDto>) {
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
            fun bind(c: ClubDto) {
                b.tvCardBadge.text = c.iconEmoji.ifBlank { "🏛" }
                b.tvCardTitle.text = c.name
                b.tvCardSubtitle.text = c.description.ifBlank { "Klub haqida ma'lumot yo'q" }
                b.tvCardMeta.text = "${c.membersCount} a'zo • #${c.category}${if (c.isMember) " • A'zosiz" else ""}"
                b.root.setOnClickListener { onClick(c) }
            }
        }
    }

    override fun onPause() {
        postAdapter.releasePlayer()
        super.onPause()
    }

    override fun onDestroy() {
        postAdapter.releasePlayer()
        super.onDestroy()
    }
}
