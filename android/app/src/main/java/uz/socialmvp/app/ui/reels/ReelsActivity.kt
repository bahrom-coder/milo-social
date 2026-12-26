package uz.socialmvp.app.ui.reels

import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.view.GestureDetector
import android.view.LayoutInflater
import android.view.MotionEvent
import android.view.View
import android.view.ViewGroup
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import androidx.media3.common.MediaItem
import androidx.media3.common.Player
import androidx.media3.exoplayer.ExoPlayer
import androidx.recyclerview.widget.RecyclerView
import androidx.viewpager2.widget.ViewPager2
import coil.load
import coil.transform.CircleCropTransformation
import kotlinx.coroutines.launch
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.BookmarkRequest
import uz.socialmvp.app.data.model.DonatePostRequest
import uz.socialmvp.app.data.model.LikeRequest
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityReelsBinding
import uz.socialmvp.app.databinding.ItemReelBinding
import uz.socialmvp.app.ui.common.bounceTap
import uz.socialmvp.app.ui.common.showGiftCelebration
import uz.socialmvp.app.ui.detail.PostDetailActivity
import uz.socialmvp.app.ui.profile.ProfileActivity
import uz.socialmvp.app.ui.shop.ShopStyleHelper

class ReelsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityReelsBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: ReelsAdapter

    private val reels = mutableListOf<Post>()
    private val pageLimit = 12
    private var offset = 0
    private var hasMore = true
    private var loading = false
    private var isMuted = false
    private var currentPosition = 0

    private var exoPlayer: ExoPlayer? = null
    private var activeHolder: ReelsAdapter.Holder? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityReelsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener { finish() }
        binding.btnReelMute.setOnClickListener {
            isMuted = !isMuted
            exoPlayer?.volume = if (isMuted) 0f else 1f
            binding.btnReelMute.text = if (isMuted) "🔇 Ovoz o'chiq" else "🔊 Ovoz yoqiq"
        }

        adapter = ReelsAdapter(
            onTogglePlay = { holder ->
                val p = exoPlayer ?: return@ReelsAdapter
                if (p.isPlaying) {
                    p.pause()
                    holder.binding.tvReelPauseBadge.visibility = View.VISIBLE
                } else {
                    p.play()
                    holder.binding.tvReelPauseBadge.visibility = View.GONE
                }
            },
            onLike = { post, doubleTap ->
                if (!doubleTap || !post.isLiked) toggleLike(post.id)
            },
            onComment = { post ->
                startActivity(
                    Intent(this, PostDetailActivity::class.java)
                        .putExtra(PostDetailActivity.EXTRA_POST_ID, post.id)
                )
            },
            onBookmark = { post -> toggleBookmark(post.id) },
            onDonate = { post -> quickDonateReel(post) },
            onAuthor = { post ->
                startActivity(
                    Intent(this, ProfileActivity::class.java)
                        .putExtra(ProfileActivity.EXTRA_USER_ID, post.userId)
                )
            }
        )

        binding.vpReels.adapter = adapter
        binding.vpReels.registerOnPageChangeCallback(object : ViewPager2.OnPageChangeCallback() {
            override fun onPageSelected(position: Int) {
                currentPosition = position
                attachPlayerToPosition(position)
                if (hasMore && position >= reels.size - 3) {
                    loadReels(reset = false)
                }
            }
        })

        loadReels(reset = true)
    }

    private fun loadReels(reset: Boolean) {
        if (loading) return
        if (!reset && !hasMore) return
        loading = true
        if (reset) {
            offset = 0
            binding.progressReels.visibility = View.VISIBLE
        }

        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getPosts(feed = "reels", limit = pageLimit, offset = offset)
                val incoming = res.posts.filter { !it.videoPath.isNullOrBlank() }
                if (reset) reels.clear()
                incoming.forEach { np -> if (reels.none { it.id == np.id }) reels.add(np) }
                offset += res.posts.size
                hasMore = res.pagination?.hasMore ?: false
                adapter.submitList(reels.toList())
                binding.tvReelsEmpty.visibility = if (reels.isEmpty()) View.VISIBLE else View.GONE
                if (reset && reels.isNotEmpty()) {
                    binding.vpReels.post { attachPlayerToPosition(currentPosition.coerceIn(0, reels.lastIndex)) }
                }
            }.onFailure { err ->
                Toast.makeText(this@ReelsActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                binding.tvReelsEmpty.visibility = if (reels.isEmpty()) View.VISIBLE else View.GONE
            }
            binding.progressReels.visibility = View.GONE
            loading = false
        }
    }

    private fun attachPlayerToPosition(pos: Int) {
        val post = reels.getOrNull(pos) ?: return
        val rv = binding.vpReels.getChildAt(0) as? RecyclerView ?: return
        val holder = rv.findViewHolderForAdapterPosition(pos) as? ReelsAdapter.Holder ?: return

        activeHolder?.binding?.reelPlayerView?.player = null
        activeHolder?.binding?.tvReelPauseBadge?.visibility = View.GONE
        activeHolder = holder

        val videoUrl = RetrofitClient.resolveUrl(post.videoPath, tokenManager)
        val player = exoPlayer ?: ExoPlayer.Builder(this).build().also {
            it.repeatMode = Player.REPEAT_MODE_ONE
            exoPlayer = it
        }
        player.volume = if (isMuted) 0f else 1f
        holder.binding.reelPlayerView.player = player
        holder.binding.tvReelPauseBadge.visibility = View.GONE

        val curTag = player.currentMediaItem?.mediaId
        if (curTag != post.id.toString()) {
            player.setMediaItem(MediaItem.Builder().setUri(Uri.parse(videoUrl)).setMediaId(post.id.toString()).build())
            player.prepare()
        }
        player.playWhenReady = true
    }

    private fun toggleLike(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.toggleLike(LikeRequest(postId))
                val idx = reels.indexOfFirst { it.id == postId }
                if (idx >= 0) {
                    reels[idx] = reels[idx].copy(isLiked = res.liked, likesCount = res.likesCount)
                    adapter.notifyItemChanged(idx, "counts")
                }
            }
        }
    }

    private fun toggleBookmark(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.toggleBookmark(BookmarkRequest(postId))
                val idx = reels.indexOfFirst { it.id == postId }
                if (idx >= 0) {
                    reels[idx] = reels[idx].copy(isBookmarked = res.bookmarked)
                    adapter.notifyItemChanged(idx, "counts")
                }
            }
        }
    }

    private fun quickDonateReel(post: Post) {
        val labels = arrayOf("🌹 Atirgul (1 000 so'm)", "☕ Qahva (3 000 so'm)", "💖 Mehr (5 000 so'm)", "🔥 Olov (10 000 so'm)")
        val codes = arrayOf("rose", "coffee", "heart", "fire")
        val amts = longArrayOf(1000L, 3000L, 5000L, 10000L)
        AlertDialog.Builder(this)
            .setTitle("🎁 @${post.username} ga Reel sovg'asi")
            .setItems(labels) { _, idx ->
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val r = api.donatePost(request = DonatePostRequest(post.id, amts[idx], "Reels donati", codes[idx]))
                        val gifPath = r.sentGift?.gifUrl?.takeIf { it.isNotBlank() }
                            ?: ShopStyleHelper.giftGifAssetPath(codes[idx])
                        showGiftCelebration(
                            gifUrl = RetrofitClient.resolveUrl(gifPath, tokenManager),
                            emoji = r.sentGift?.emoji ?: "🎁",
                            title = "Sovg'a yuborildi!",
                            subtitle = "@${post.username} ga ${amts[idx]} so'm"
                        )
                    }.onFailure { err ->
                        Toast.makeText(this@ReelsActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    override fun onResume() {
        super.onResume()
        if (reels.isNotEmpty()) {
            binding.vpReels.post { attachPlayerToPosition(currentPosition.coerceIn(0, reels.lastIndex)) }
        }
    }

    override fun onPause() {
        exoPlayer?.pause()
        super.onPause()
    }

    override fun onDestroy() {
        runCatching {
            activeHolder?.binding?.reelPlayerView?.player = null
            exoPlayer?.release()
        }
        exoPlayer = null
        activeHolder = null
        super.onDestroy()
    }

    private class ReelsAdapter(
        private val onTogglePlay: (Holder) -> Unit,
        private val onLike: (Post, Boolean) -> Unit,
        private val onComment: (Post) -> Unit,
        private val onBookmark: (Post) -> Unit,
        private val onDonate: (Post) -> Unit,
        private val onAuthor: (Post) -> Unit
    ) : RecyclerView.Adapter<ReelsAdapter.Holder>() {

        private var items: List<Post> = emptyList()

        fun submitList(list: List<Post>) {
            items = list
            notifyDataSetChanged()
        }

        class Holder(val binding: ItemReelBinding) : RecyclerView.ViewHolder(binding.root)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
            val b = ItemReelBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return Holder(b)
        }

        override fun getItemCount(): Int = items.size

        override fun onBindViewHolder(holder: Holder, position: Int, payloads: MutableList<Any>) {
            if (payloads.contains("counts")) {
                bindCounts(holder, items[position])
                return
            }
            super.onBindViewHolder(holder, position, payloads)
        }

        override fun onBindViewHolder(holder: Holder, position: Int) {
            val post = items[position]
            val b = holder.binding
            val shopBadge = ShopStyleHelper.badgeEmoji(post.equippedBadge)
            b.tvReelUsername.text = if (shopBadge.isNotEmpty()) "@${post.username} $shopBadge" else "@${post.username}"
            b.tvReelCaption.text = post.content.ifBlank { "🎬 Video Reel" }
            b.tvReelCaption.visibility = if (post.content.isBlank()) View.GONE else View.VISIBLE

            if (!post.authorAvatar.isNullOrBlank()) {
                b.ivReelAvatar.load(RetrofitClient.resolveUrl(post.authorAvatar)) {
                    transformations(CircleCropTransformation())
                    placeholder(R.drawable.ic_avatar_default)
                    error(R.drawable.ic_avatar_default)
                }
            } else {
                b.ivReelAvatar.setImageResource(R.drawable.ic_avatar_default)
            }
            ShopStyleHelper.applyAvatarFrame(b.ivReelAvatar, post.equippedFrame, borderDp = 2)

            bindCounts(holder, post)

            b.reelAuthorRow.setOnClickListener { onAuthor(post) }
            b.btnReelLike.setOnClickListener {
                it.bounceTap()
                onLike(post, false)
            }
            b.btnReelComment.setOnClickListener { onComment(post) }
            b.btnReelBookmark.setOnClickListener {
                it.bounceTap()
                onBookmark(post)
            }
            b.btnReelDonate.setOnClickListener {
                it.bounceTap()
                onDonate(post)
            }

            val detector = GestureDetector(b.root.context, object : GestureDetector.SimpleOnGestureListener() {
                override fun onDown(e: MotionEvent): Boolean = true
                override fun onSingleTapConfirmed(e: MotionEvent): Boolean {
                    onTogglePlay(holder)
                    return true
                }
                override fun onDoubleTap(e: MotionEvent): Boolean {
                    triggerHeart(b)
                    onLike(post, true)
                    return true
                }
            })
            b.reelPlayerView.setOnTouchListener { _, ev -> detector.onTouchEvent(ev) }
        }

        private fun bindCounts(holder: Holder, post: Post) {
            val b = holder.binding
            val ctx = b.root.context
            b.tvReelLikeCount.text = post.likesCount.toString()
            b.tvReelCommentCount.text = post.commentsCount.toString()
            b.ivReelLikeIcon.setImageResource(if (post.isLiked) R.drawable.ic_heart_filled else R.drawable.ic_heart)
            b.ivReelLikeIcon.setColorFilter(
                ContextCompat.getColor(ctx, if (post.isLiked) R.color.badge_red else R.color.brand_on_primary)
            )
            b.ivReelBookmarkIcon.setColorFilter(
                ContextCompat.getColor(ctx, if (post.isBookmarked) R.color.brand_primary else R.color.brand_on_primary)
            )
            b.tvReelBookmarkLbl.text = if (post.isBookmarked) "Saqlandi" else "Saqla"
        }

        private fun triggerHeart(b: ItemReelBinding) {
            b.ivReelHeartFlash.animate().cancel()
            b.ivReelHeartFlash.visibility = View.VISIBLE
            b.ivReelHeartFlash.scaleX = 0.4f
            b.ivReelHeartFlash.scaleY = 0.4f
            b.ivReelHeartFlash.alpha = 1f
            b.ivReelHeartFlash.animate()
                .scaleX(1.25f)
                .scaleY(1.25f)
                .setDuration(190L)
                .withEndAction {
                    b.ivReelHeartFlash.animate()
                        .alpha(0f)
                        .setDuration(260L)
                        .withEndAction { b.ivReelHeartFlash.visibility = View.GONE }
                        .start()
                }
                .start()
        }
    }
}
