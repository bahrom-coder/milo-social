package uz.socialmvp.app.ui.detail

import android.content.Intent
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import coil.load
import kotlinx.coroutines.launch
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.Comment
import uz.socialmvp.app.data.model.CreateCommentRequest
import uz.socialmvp.app.data.model.DeleteCommentRequest
import uz.socialmvp.app.data.model.LikeRequest
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.model.UpdateCommentRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityPostDetailBinding
import uz.socialmvp.app.databinding.ItemCommentBinding
import uz.socialmvp.app.ui.common.showFullscreenImageViewer
import uz.socialmvp.app.ui.profile.ProfileActivity

class PostDetailActivity : AppCompatActivity() {

    private lateinit var binding: ActivityPostDetailBinding
    private lateinit var tokenManager: TokenManager
    private var postId: Int = 0
    private var replyParentId: Int? = null
    private var comments = mutableListOf<Comment>()
    private lateinit var adapter: CommentAdapter

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityPostDetailBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        postId = intent.getIntExtra(EXTRA_POST_ID, 0)
        if (postId <= 0) {
            finish()
            return
        }

        binding.btnBack.setOnClickListener { finish() }

        adapter = CommentAdapter(
            onAuthorClick = { c ->
                startActivity(
                    Intent(this, ProfileActivity::class.java)
                        .putExtra(ProfileActivity.EXTRA_USER_ID, c.userId)
                )
            },
            onReplyClick = { c ->
                replyParentId = c.id
                binding.tvReplyBanner.text = "↩ @${c.username} izohiga javob (bekor qilish uchun bosing)"
                binding.tvReplyBanner.visibility = View.VISIBLE
            },
            onEditClick = { c -> showEditCommentDialog(c) },
            onDeleteClick = { c -> deleteComment(c) }
        )

        binding.tvReplyBanner.setOnClickListener {
            replyParentId = null
            binding.tvReplyBanner.visibility = View.GONE
        }

        binding.recyclerComments.layoutManager = LinearLayoutManager(this)
        binding.recyclerComments.adapter = adapter

        binding.btnSendComment.setOnClickListener { sendComment() }
        binding.btnCommentSticker.setOnClickListener { pickCommentSticker() }
        binding.btnDetailLike.setOnClickListener { toggleLike() }

        loadPostAndComments()
    }

    private fun loadPostAndComments() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val postRes = api.getSinglePost(postId)
                bindPost(postRes.post)

                val commentsRes = api.getComments(postId)
                comments = commentsRes.comments.toMutableList()
                adapter.submit(comments)
            } catch (e: Exception) {
                Toast.makeText(this@PostDetailActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun bindPost(post: Post) {
        binding.tvDetailAuthor.text = "@${post.username}"
        binding.tvDetailDate.text = post.createdAt
        binding.tvDetailContent.text = post.content

        if (!post.imagePath.isNullOrBlank()) {
            val imgUrl = RetrofitClient.resolveUrl(post.imagePath, tokenManager)
            binding.ivDetailImage.visibility = View.VISIBLE
            binding.ivDetailImage.load(imgUrl) { crossfade(true) }
            binding.ivDetailImage.setOnClickListener {
                showFullscreenImageViewer(imgUrl, post.content.takeIf { it.isNotBlank() })
            }
        } else {
            binding.ivDetailImage.visibility = View.GONE
            binding.ivDetailImage.setOnClickListener(null)
        }

        binding.btnDetailLike.text = "${if (post.isLiked) "♥" else "♡"} ${post.likesCount}"
        binding.tvDetailCommentsCount.text = "Izohlar (${post.commentsCount})"
        binding.tvDetailAuthor.setOnClickListener {
            startActivity(
                Intent(this, ProfileActivity::class.java)
                    .putExtra(ProfileActivity.EXTRA_USER_ID, post.userId)
            )
        }
    }

    private fun toggleLike() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.toggleLike(LikeRequest(postId))
                binding.btnDetailLike.text = "${if (res.liked) "♥" else "♡"} ${res.likesCount}"
            } catch (e: Exception) {
                Toast.makeText(this@PostDetailActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun sendComment() {
        val text = binding.etNewComment.text?.toString()?.trim().orEmpty()
        if (text.isEmpty()) return

        binding.btnSendComment.isEnabled = false
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.addComment(CreateCommentRequest(postId, text, replyParentId))
                replyParentId = null
                binding.tvReplyBanner.visibility = View.GONE
                binding.etNewComment.text?.clear()
                binding.tvDetailCommentsCount.text = "Izohlar (${res.commentsCount})"
                comments = api.getComments(postId).comments.toMutableList()
                adapter.submit(comments)
            } catch (e: Exception) {
                Toast.makeText(this@PostDetailActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            } finally {
                binding.btnSendComment.isEnabled = true
            }
        }
    }

    private fun pickCommentSticker() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val stickers = api.getStickers().stickers
                if (stickers.isEmpty()) return@runCatching
                val labels = stickers.map { "${it.emoji} ${it.label}" }.toTypedArray()
                AlertDialog.Builder(this@PostDetailActivity)
                    .setTitle("😄 Stiker tanlang")
                    .setItems(labels) { _, idx ->
                        val st = stickers[idx]
                        lifecycleScope.launch {
                            runCatching {
                                val res = api.addComment(CreateCommentRequest(postId, "", replyParentId, st.code))
                                replyParentId = null
                                binding.tvReplyBanner.visibility = View.GONE
                                binding.tvDetailCommentsCount.text = "Izohlar (${res.commentsCount})"
                                comments = api.getComments(postId).comments.toMutableList()
                                adapter.submit(comments)
                            }
                        }
                    }
                    .show()
            }
        }
    }

    private fun showEditCommentDialog(comment: Comment) {
        val input = EditText(this).apply { setText(comment.content) }
        AlertDialog.Builder(this)
            .setTitle("Izohni tahrirlash")
            .setView(input)
            .setPositiveButton("Saqlash") { _, _ ->
                val text = input.text.toString().trim()
                if (text.isNotEmpty()) {
                    val api = RetrofitClient.getApiService(tokenManager)
                    lifecycleScope.launch {
                        try {
                            val res = api.updateComment(request = UpdateCommentRequest(comment.id, text))
                            val idx = comments.indexOfFirst { it.id == comment.id }
                            if (idx >= 0) {
                                comments[idx] = res.comment
                                adapter.submit(comments)
                            }
                        } catch (e: Exception) {
                            Toast.makeText(this@PostDetailActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                        }
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun deleteComment(comment: Comment) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.deleteComment(request = DeleteCommentRequest(comment.id))
                comments.removeAll { it.id == comment.id }
                adapter.submit(comments)
                binding.tvDetailCommentsCount.text = "Izohlar (${res.commentsCount})"
            } catch (e: Exception) {
                Toast.makeText(this@PostDetailActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private class CommentAdapter(
        private val onAuthorClick: (Comment) -> Unit,
        private val onReplyClick: (Comment) -> Unit,
        private val onEditClick: (Comment) -> Unit,
        private val onDeleteClick: (Comment) -> Unit
    ) : RecyclerView.Adapter<CommentAdapter.Holder>() {

        private var items: List<Comment> = emptyList()

        fun submit(list: List<Comment>) {
            items = list.toList()
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
            val b = ItemCommentBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return Holder(b)
        }

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])

        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemCommentBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(c: Comment) {
                val d = b.root.resources.displayMetrics.density
                val startPad = ((if (c.parentCommentId != null) 34 else 14) * d).toInt()
                b.commentContentWrap.setPadding(startPad, (10 * d).toInt(), (14 * d).toInt(), (10 * d).toInt())
                b.tvCommentAuthor.text = "@${c.username}"
                b.tvCommentDate.text = c.createdAt + if (c.updatedAt != null) " (tahrirlangan)" else ""
                b.tvCommentBody.visibility = if (c.content.isBlank()) View.GONE else View.VISIBLE
                b.tvCommentBody.text = c.content
                if (c.sticker != null) {
                    b.tvCommentSticker.visibility = View.VISIBLE
                    b.tvCommentSticker.text = "${c.sticker.emoji} ${c.sticker.label}"
                } else {
                    b.tvCommentSticker.visibility = View.GONE
                }
                b.btnEditComment.visibility = if (c.isOwner) View.VISIBLE else View.GONE
                b.btnDeleteComment.visibility = if (c.canDelete) View.VISIBLE else View.GONE

                b.tvCommentAuthor.setOnClickListener { onAuthorClick(c) }
                b.btnReplyComment.setOnClickListener { onReplyClick(c) }
                b.btnEditComment.setOnClickListener { onEditClick(c) }
                b.btnDeleteComment.setOnClickListener { onDeleteClick(c) }
            }
        }
    }

    companion object {
        const val EXTRA_POST_ID = "extra_post_id"
    }
}
