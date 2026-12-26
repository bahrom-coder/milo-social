package uz.socialmvp.app.ui.feed

import android.content.Intent
import android.graphics.Color
import android.net.Uri
import android.text.SpannableString
import android.text.Spanned
import android.text.TextPaint
import android.text.method.LinkMovementMethod
import android.text.style.ClickableSpan
import android.view.GestureDetector
import android.view.Gravity
import android.view.LayoutInflater
import android.view.MotionEvent
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import androidx.core.content.ContextCompat
import androidx.media3.common.MediaItem
import androidx.media3.exoplayer.ExoPlayer
import androidx.media3.ui.PlayerView
import androidx.recyclerview.widget.DiffUtil
import androidx.recyclerview.widget.ListAdapter
import androidx.recyclerview.widget.RecyclerView
import coil.load
import coil.transform.CircleCropTransformation
import uz.socialmvp.app.R
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ItemPostBinding
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.bounceTap
import uz.socialmvp.app.ui.common.showFullscreenImageViewer
import uz.socialmvp.app.ui.common.showFullscreenVideoPlayer
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.ui.shop.ShopStyleHelper
import java.util.regex.Pattern

class PostAdapter(
    private val onLikeClick: (Post) -> Unit,
    private val onCommentClick: (Post) -> Unit,
    private val onAuthorClick: (Post) -> Unit,
    private val onRepostClick: ((Post) -> Unit)? = null,
    private val onBookmarkClick: ((Post) -> Unit)? = null,
    private val onHashtagClick: ((String) -> Unit)? = null,
    private val onMentionClick: ((String) -> Unit)? = null,
    private val onEditClick: ((Post) -> Unit)? = null,
    private val onDeleteClick: ((Post) -> Unit)? = null,
    private val onReportClick: ((Post) -> Unit)? = null,
    private val onReactionClick: ((Post, String) -> Unit)? = null,
    private val onVotePollClick: ((Int) -> Unit)? = null,
    private val onVideoClick: ((Post) -> Unit)? = null,
    private val onPinClick: ((Post) -> Unit)? = null,
    private val onPublishDraftClick: ((Post) -> Unit)? = null,
    private val onAddNoteClick: ((Post) -> Unit)? = null,
    private val onVoteNoteClick: ((Int, Boolean) -> Unit)? = null,
    private val onPlayAudioClick: ((Post) -> Unit)? = null,
    private val onUnlockClick: ((Post) -> Unit)? = null,
    private val onDebateVoteClick: ((Post, String) -> Unit)? = null,
    private val onShareCardClick: ((Post) -> Unit)? = null,
    private val onTranslateClick: ((Post) -> Unit)? = null,
    private val onSummarizeClick: ((Post) -> Unit)? = null,
    private val onClubClick: ((Int) -> Unit)? = null,
    private val onDonateClick: ((Post) -> Unit)? = null,
    private val onPaidUnlockClick: ((Post) -> Unit)? = null,
    private val onRemixClick: ((Post) -> Unit)? = null
) : ListAdapter<Post, PostAdapter.PostViewHolder>(DiffCallback) {

    private var activePlayer: ExoPlayer? = null
    private var activePlayerView: PlayerView? = null
    private var activeVideoPostId: Int = -1

    fun releasePlayer() {
        runCatching {
            activePlayerView?.player = null
            activePlayer?.release()
        }
        activePlayerView = null
        activePlayer = null
        activeVideoPostId = -1
    }

    private fun playInlineVideo(targetBinding: ItemPostBinding, postId: Int, videoUrl: String) {
        val prevId = activeVideoPostId
        releasePlayer()
        if (prevId != -1 && prevId != postId) {
            val prevIndex = currentList.indexOfFirst { it.id == prevId }
            if (prevIndex >= 0) notifyItemChanged(prevIndex)
        }
        val player = ExoPlayer.Builder(targetBinding.root.context).build().apply {
            setMediaItem(MediaItem.fromUri(Uri.parse(videoUrl)))
            prepare()
            playWhenReady = true
        }
        activePlayer = player
        activePlayerView = targetBinding.postVideoPlayer
        activeVideoPostId = postId
        targetBinding.postVideoPlayer.player = player
        targetBinding.postVideoCard.visibility = View.VISIBLE
        targetBinding.btnPostVideo.visibility = View.GONE
    }

    override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): PostViewHolder {
        val binding = ItemPostBinding.inflate(
            LayoutInflater.from(parent.context),
            parent,
            false
        )
        return PostViewHolder(binding)
    }

    override fun onBindViewHolder(holder: PostViewHolder, position: Int) {
        holder.bind(getItem(position))
    }

    override fun onViewRecycled(holder: PostViewHolder) {
        if (holder.boundPostId == activeVideoPostId) {
            releasePlayer()
        }
        super.onViewRecycled(holder)
    }

    inner class PostViewHolder(
        private val binding: ItemPostBinding
    ) : RecyclerView.ViewHolder(binding.root) {

        var boundPostId: Int = -1

        fun bind(post: Post) {
            boundPostId = post.id
            binding.tvPinnedBadge.visibility = if (post.isPinned) View.VISIBLE else View.GONE
            if (post.status != "published") {
                binding.btnPublishDraft.visibility = View.VISIBLE
                binding.btnPublishDraft.text = if (post.status == "scheduled") "📅 Rejalashtirilgan • Nashr qilish" else "📝 Qoralama • Nashr qilish"
                binding.btnPublishDraft.setOnClickListener { onPublishDraftClick?.invoke(post) }
            } else {
                binding.btnPublishDraft.visibility = View.GONE
            }

            val shopBadge = ShopStyleHelper.badgeEmoji(post.equippedBadge)
            binding.tvUsername.text = if (shopBadge.isNotEmpty()) "@${post.username} $shopBadge" else "@${post.username}"
            binding.tvDate.text = post.createdAt + if (post.updatedAt != null) " (tahr.) • 🌐" else " • 🌐"

            if (!post.authorAvatar.isNullOrBlank()) {
                binding.ivAuthorAvatar.load(RetrofitClient.resolveUrl(post.authorAvatar)) {
                    transformations(CircleCropTransformation())
                    placeholder(R.drawable.ic_avatar_default)
                    error(R.drawable.ic_avatar_default)
                }
            } else {
                binding.ivAuthorAvatar.setImageResource(R.drawable.ic_avatar_default)
            }
            ShopStyleHelper.applyAvatarFrame(binding.ivAuthorAvatar, post.equippedFrame, borderDp = 2)

            if (!post.communityName.isNullOrBlank() && post.communityId != null) {
                binding.tvClubBadge.visibility = View.VISIBLE
                binding.tvClubBadge.text = "${post.communityIcon ?: "✨"} ${post.communityName}"
                binding.tvClubBadge.setOnClickListener { onClubClick?.invoke(post.communityId) }
            } else {
                binding.tvClubBadge.visibility = View.GONE
            }

            val capText = buildString {
                if (!post.expiresAt.isNullOrBlank()) append("⏳ Muddat: ${post.expiresAt}  ")
                if (post.maxViews != null) append("👁 Limit: ${post.viewsCount}/${post.maxViews}")
            }.trim()
            if (capText.isNotEmpty()) {
                binding.tvCapsuleBadge.visibility = View.VISIBLE
                binding.tvCapsuleBadge.text = capText
            } else {
                binding.tvCapsuleBadge.visibility = View.GONE
            }

            if (!post.amaQuestionText.isNullOrBlank()) {
                binding.tvAmaQuestion.visibility = View.VISIBLE
                binding.tvAmaQuestion.text = "🎭 Anonim savol: ${post.amaQuestionText}"
            } else {
                binding.tvAmaQuestion.visibility = View.GONE
            }

            if (post.isPaid) {
                binding.tvPaidBadge.visibility = View.VISIBLE
                binding.tvPaidBadge.text = when {
                    post.isPaidLocked -> "🔒 Pullik post • ${post.priceUzs} so'm"
                    post.isOwner -> "💎 Pullik post • ${post.priceUzs} so'm (${post.paidBuyersCount} xaridor)"
                    else -> "🔓 Sotib olingan • ${post.priceUzs} so'm"
                }
            } else {
                binding.tvPaidBadge.visibility = View.GONE
            }

            if (post.content.isNotBlank()) {
                binding.tvContent.visibility = View.VISIBLE
                binding.tvContent.text = buildRichSpannable(post.content)
                binding.tvContent.movementMethod = LinkMovementMethod.getInstance()
            } else {
                binding.tvContent.visibility = View.GONE
            }

            if (post.isPaidLocked) {
                binding.paidPaywallBox.visibility = View.VISIBLE
                binding.tvPaidPaywallTitle.text = "🔒 To'liq kontent to'lovdan so'ng ochiladi (${post.paidBuyersCount} xaridor)"
                binding.btnUnlockPaidPost.text = "🔓 ${post.priceUzs} so'm to'lab ochish"
                binding.btnUnlockPaidPost.setOnClickListener { onPaidUnlockClick?.invoke(post) }
            } else {
                binding.paidPaywallBox.visibility = View.GONE
            }

            if (!post.audioPath.isNullOrBlank()) {
                binding.btnPlayPostAudio.visibility = View.VISIBLE
                binding.btnPlayPostAudio.setOnClickListener { onPlayAudioClick?.invoke(post) }
            } else {
                binding.btnPlayPostAudio.visibility = View.GONE
            }

            if (post.hasUnlockSecret) {
                binding.unlockBox.visibility = View.VISIBLE
                if (post.isUnlocked) {
                    binding.tvUnlockText.text = "🔓 Yashirin Subtext:\n${post.unlockSecretText.orEmpty()}"
                    binding.btnUnlockPost.visibility = View.GONE
                } else {
                    binding.tvUnlockText.text = "🔐 Savol: ${post.unlockQuestion.orEmpty()}"
                    binding.btnUnlockPost.visibility = View.VISIBLE
                    binding.btnUnlockPost.setOnClickListener { onUnlockClick?.invoke(post) }
                }
            } else {
                binding.unlockBox.visibility = View.GONE
            }

            val ctx = binding.root.context
            val textColor = ContextCompat.getColor(ctx, R.color.text_primary)
            val mutedColor = ContextCompat.getColor(ctx, R.color.text_secondary)
            val primaryColor = ContextCompat.getColor(ctx, R.color.brand_primary)

            binding.debateBox.removeAllViews()
            val deb = post.debate
            if (deb != null) {
                binding.debateBox.visibility = View.VISIBLE
                val total = deb.sideACount + deb.sideBCount
                val pA = if (total > 0) (deb.sideACount * 100) / total else 50
                val pB = if (total > 0) 100 - pA else 50
                binding.debateBox.addView(TextView(ctx).apply {
                    text = "⚖️ ${deb.topic}"
                    textSize = 14f
                    setTextColor(textColor)
                    setTypeface(typeface, android.graphics.Typeface.BOLD)
                })
                val row = LinearLayout(ctx).apply {
                    orientation = LinearLayout.HORIZONTAL
                    setPadding(0, 12, 0, 6)
                }
                val bA = Button(ctx, null, android.R.attr.borderlessButtonStyle).apply {
                    text = "${deb.sideALabel} (${deb.sideACount} • $pA%)"
                    isAllCaps = false
                    textSize = 12.5f
                    setTextColor(primaryColor)
                    setBackgroundResource(R.drawable.bg_card_surface)
                    minHeight = 0
                    setPadding(24, 14, 24, 14)
                    layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f).apply { marginEnd = 10 }
                    setOnClickListener { onDebateVoteClick?.invoke(post, "A") }
                }
                val bB = Button(ctx, null, android.R.attr.borderlessButtonStyle).apply {
                    text = "${deb.sideBLabel} (${deb.sideBCount} • $pB%)"
                    isAllCaps = false
                    textSize = 12.5f
                    setTextColor(textColor)
                    setBackgroundResource(R.drawable.bg_card_surface)
                    minHeight = 0
                    setPadding(24, 14, 24, 14)
                    layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
                    setOnClickListener { onDebateVoteClick?.invoke(post, "B") }
                }
                row.addView(bA)
                row.addView(bB)
                binding.debateBox.addView(row)
                (deb.recentA + deb.recentB).take(4).forEach { arg ->
                    binding.debateBox.addView(TextView(ctx).apply {
                        text = "• @${arg.username}: ${arg.argument}"
                        textSize = 12f
                        setTextColor(mutedColor)
                    })
                }
            } else {
                binding.debateBox.visibility = View.GONE
            }

            binding.threadBox.removeAllViews()
            if (post.threadItems.isNotEmpty()) {
                binding.threadBox.visibility = View.VISIBLE
                val totalParts = post.threadItems.size + 1
                post.threadItems.forEach { ti ->
                    binding.threadBox.addView(TextView(ctx).apply {
                        text = "🧵 ${ti.threadOrder}/$totalParts: ${ti.content}"
                        textSize = 13f
                        setTextColor(textColor)
                        setPadding(0, 4, 0, 4)
                    })
                }
            } else {
                binding.threadBox.visibility = View.GONE
            }

            val gallery = if (post.images.isNotEmpty()) post.images else listOfNotNull(post.imagePath)
            binding.galleryContainer.removeAllViews()
            binding.ivHeartFlash.visibility = View.GONE
            if (gallery.size == 1) {
                val singleUrl = RetrofitClient.resolveUrl(gallery[0])
                binding.ivPostImage.visibility = View.VISIBLE
                binding.galleryScroll.visibility = View.GONE
                binding.ivPostImage.load(singleUrl) {
                    crossfade(true)
                }
                val detector = GestureDetector(ctx, object : GestureDetector.SimpleOnGestureListener() {
                    override fun onDoubleTap(e: MotionEvent): Boolean {
                        triggerHeartOverlay()
                        binding.btnLike.bounceTap()
                        if (!post.isLiked) onLikeClick(post)
                        return true
                    }
                    override fun onSingleTapConfirmed(e: MotionEvent): Boolean {
                        ctx.showFullscreenImageViewer(singleUrl, post.content.takeIf { it.isNotBlank() })
                        return true
                    }
                })
                binding.ivPostImage.setOnTouchListener { _, ev ->
                    detector.onTouchEvent(ev)
                    true
                }
            } else if (gallery.size > 1) {
                binding.ivPostImage.visibility = View.GONE
                binding.ivPostImage.setOnTouchListener(null)
                binding.galleryScroll.visibility = View.VISIBLE
                gallery.forEach { rel ->
                    val imgUrl = RetrofitClient.resolveUrl(rel)
                    val iv = ImageView(ctx).apply {
                        layoutParams = LinearLayout.LayoutParams(420, 420).apply { marginEnd = 12 }
                        scaleType = ImageView.ScaleType.CENTER_CROP
                        setBackgroundResource(R.drawable.bg_search_pill)
                        clipToOutline = true
                        load(imgUrl) {
                            crossfade(true)
                        }
                        setOnClickListener {
                            ctx.showFullscreenImageViewer(imgUrl, post.content.takeIf { it.isNotBlank() })
                        }
                    }
                    binding.galleryContainer.addView(iv)
                }
            } else {
                binding.ivPostImage.visibility = View.GONE
                binding.ivPostImage.setOnTouchListener(null)
                binding.ivPostImage.setImageDrawable(null)
                binding.galleryScroll.visibility = View.GONE
            }

            val lp = post.linkPreview
            if (lp != null && lp.url.startsWith("http")) {
                binding.btnLinkPreview.visibility = View.VISIBLE
                binding.btnLinkPreview.text = "🔗 ${lp.title.ifBlank { lp.domain }}\n${lp.domain}"
                binding.btnLinkPreview.setOnClickListener {
                    binding.root.context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(lp.url)))
                }
            } else {
                binding.btnLinkPreview.visibility = View.GONE
            }

            if (!post.videoPath.isNullOrBlank()) {
                val videoUrl = RetrofitClient.resolveUrl(post.videoPath)
                val isPlayingHere = (activeVideoPostId == post.id && activePlayer != null)
                if (isPlayingHere) {
                    binding.postVideoCard.visibility = View.VISIBLE
                    binding.btnPostVideo.visibility = View.GONE
                    if (binding.postVideoPlayer.player !== activePlayer) {
                        activePlayerView?.player = null
                        binding.postVideoPlayer.player = activePlayer
                        activePlayerView = binding.postVideoPlayer
                    }
                } else {
                    binding.postVideoPlayer.player = null
                    binding.postVideoCard.visibility = View.GONE
                    binding.btnPostVideo.visibility = View.VISIBLE
                    val remixPrefix = when {
                        post.remixOf != null && post.remixMode == "stitch" -> "✂️ Stitch → @${post.remixOf.username} • "
                        post.remixOf != null -> "🎬 Duet → @${post.remixOf.username} • "
                        else -> ""
                    }
                    binding.btnPostVideo.text = "▶ ${remixPrefix}Videoni ijro etish"
                }
                binding.btnPostVideo.setOnClickListener {
                    playInlineVideo(binding, post.id, videoUrl)
                }
                binding.btnVideoFullscreen.setOnClickListener {
                    releasePlayer()
                    binding.postVideoCard.visibility = View.GONE
                    binding.btnPostVideo.visibility = View.VISIBLE
                    binding.root.context.showFullscreenVideoPlayer(videoUrl)
                }
            } else {
                if (activeVideoPostId == post.id) releasePlayer()
                binding.postVideoPlayer.player = null
                binding.postVideoCard.visibility = View.GONE
                binding.btnPostVideo.visibility = View.GONE
            }

            // Repost yoki Duet / Stitch manba ko'rinishi
            val orig = post.repostOf
            val rx = post.remixOf
            if (orig != null) {
                binding.repostBox.visibility = View.VISIBLE
                binding.tvRepostAuthor.text = "@${orig.username}"
                binding.tvRepostContent.text = orig.content.ifBlank { if (orig.videoPath != null) "[Video]" else "[Rasm]" }
                binding.repostBox.setOnClickListener(null)
            } else if (rx != null) {
                val modeTitle = if (post.remixMode == "stitch") "✂️ Stitch" else "🎬 Duet"
                binding.repostBox.visibility = View.VISIBLE
                binding.tvRepostAuthor.text = "$modeTitle • @${rx.username}"
                binding.tvRepostContent.text = (rx.content.ifBlank { "[Asl video]" }) + if (!rx.videoPath.isNullOrBlank()) "\n▶ Asl videoni ko'rish" else ""
                binding.repostBox.setOnClickListener {
                    if (!rx.videoPath.isNullOrBlank()) {
                        ctx.showFullscreenVideoPlayer(RetrofitClient.resolveUrl(rx.videoPath))
                    }
                }
            } else if (post.repostDeleted) {
                binding.repostBox.visibility = View.VISIBLE
                binding.tvRepostAuthor.text = ""
                binding.tvRepostContent.text = "Asl post o'chirilgan."
                binding.repostBox.setOnClickListener(null)
            } else {
                binding.repostBox.visibility = View.GONE
                binding.repostBox.setOnClickListener(null)
            }

            // So'rovnoma (Poll)
            val poll = post.poll
            binding.pollContainer.removeAllViews()
            if (poll != null) {
                binding.pollContainer.visibility = View.VISIBLE
                val qTv = TextView(ctx).apply {
                    text = poll.question
                    textSize = 14f
                    setTextColor(textColor)
                    setTypeface(typeface, android.graphics.Typeface.BOLD)
                    setPadding(0, 0, 0, 10)
                }
                binding.pollContainer.addView(qTv)
                poll.options.forEach { opt ->
                    val voted = poll.userVotedOptionId == opt.id
                    val optBtn = Button(ctx, null, android.R.attr.borderlessButtonStyle).apply {
                        text = "${opt.text}${if (voted) " ✓" else ""} — ${opt.percentage}% (${opt.votesCount})"
                        isAllCaps = false
                        textSize = 13f
                        gravity = Gravity.START or Gravity.CENTER_VERTICAL
                        setTextColor(if (voted) primaryColor else textColor)
                        setBackgroundResource(if (voted) R.drawable.bg_chip_soft else R.drawable.bg_search_pill)
                        minHeight = 0
                        setPadding(28, 18, 28, 18)
                        layoutParams = LinearLayout.LayoutParams(
                            LinearLayout.LayoutParams.MATCH_PARENT,
                            LinearLayout.LayoutParams.WRAP_CONTENT
                        ).apply { bottomMargin = 10 }
                        setOnClickListener { onVotePollClick?.invoke(opt.id) }
                    }
                    binding.pollContainer.addView(optBtn)
                }
                val totalTv = TextView(ctx).apply {
                    text = "Jami ovozlar: ${poll.totalVotes}"
                    textSize = 12f
                    setTextColor(mutedColor)
                }
                binding.pollContainer.addView(totalTv)
            } else {
                binding.pollContainer.visibility = View.GONE
            }

            binding.contextNotesContainer.removeAllViews()
            if (post.contextNotes.isNotEmpty()) {
                binding.contextNotesContainer.visibility = View.VISIBLE
                post.contextNotes.forEach { note ->
                    val tv = TextView(ctx).apply {
                        text = "💡 Subtext (@${note.username}): ${note.noteText}"
                        textSize = 13f
                        setTextColor(textColor)
                    }
                    val voteRow = LinearLayout(ctx).apply { orientation = LinearLayout.HORIZONTAL }
                    val up = Button(ctx, null, android.R.attr.borderlessButtonStyle).apply {
                        text = "👍 ${note.helpfulCount}"
                        isAllCaps = false
                        setTextColor(mutedColor)
                        minHeight = 0
                        setPadding(12, 8, 20, 8)
                        setOnClickListener { onVoteNoteClick?.invoke(note.id, true) }
                    }
                    val down = Button(ctx, null, android.R.attr.borderlessButtonStyle).apply {
                        text = "👎 ${note.unhelpfulCount}"
                        isAllCaps = false
                        setTextColor(mutedColor)
                        minHeight = 0
                        setPadding(12, 8, 20, 8)
                        setOnClickListener { onVoteNoteClick?.invoke(note.id, false) }
                    }
                    voteRow.addView(up)
                    voteRow.addView(down)
                    binding.contextNotesContainer.addView(tv)
                    binding.contextNotesContainer.addView(voteRow)
                }
            } else {
                binding.contextNotesContainer.visibility = View.GONE
            }

            val redColor = ContextCompat.getColor(ctx, R.color.badge_red)

            binding.btnPillLikes.text = "${post.likesCount}"
            binding.btnPillComments.text = "${post.commentsCount}"
            binding.btnPillReposts.visibility = View.GONE

            binding.btnLike.setIconResource(if (post.isLiked) R.drawable.ic_heart_filled else R.drawable.ic_heart)
            binding.btnLike.iconTint = android.content.res.ColorStateList.valueOf(if (post.isLiked) redColor else textColor)
            binding.btnLike.text = "${post.likesCount}"
            binding.btnLike.setTextColor(if (post.isLiked) redColor else textColor)

            binding.btnComment.setIconResource(R.drawable.ic_comment)
            binding.btnComment.iconTint = android.content.res.ColorStateList.valueOf(textColor)
            binding.btnComment.text = "${post.commentsCount}"

            binding.btnRepost.visibility = if (post.isPaid) View.GONE else View.VISIBLE
            binding.btnRepost.setIconResource(R.drawable.ic_repost)
            binding.btnRepost.iconTint = android.content.res.ColorStateList.valueOf(textColor)
            binding.btnRepost.text = "${post.repostsCount}"

            binding.btnBookmark.text = if (post.isBookmarked) "Saqlandi" else "Saqlash"
            binding.btnBookmarkIcon.setColorFilter(if (post.isBookmarked) primaryColor else mutedColor)
            binding.btnBookmarkIcon.setOnClickListener {
                it.bounceTap()
                onBookmarkClick?.invoke(post)
            }
            binding.tvViewsCount.text = "${post.viewsCount}"
            binding.btnAddNote.visibility = if (post.isPaidLocked) View.GONE else View.VISIBLE
            binding.btnAddNote.setOnClickListener { onAddNoteClick?.invoke(post) }
            binding.btnShareCard.visibility = if (post.isPaidLocked) View.GONE else View.VISIBLE
            binding.btnShareCard.setOnClickListener { onShareCardClick?.invoke(post) }
            binding.btnTranslatePost.visibility = if (!post.isPaidLocked && post.content.isNotBlank() && onTranslateClick != null) View.VISIBLE else View.GONE
            binding.btnTranslatePost.setOnClickListener { onTranslateClick?.invoke(post) }
            binding.btnSummarizePost.visibility = if (!post.isPaidLocked && post.content.isNotBlank() && onSummarizeClick != null) View.VISIBLE else View.GONE
            binding.btnSummarizePost.setOnClickListener { onSummarizeClick?.invoke(post) }
            binding.postExtraToolsRow.visibility = View.GONE
            binding.btnPostMore.setOnClickListener { openPostActionsSheet(post) }
            binding.btnBottomMore.setOnClickListener { openPostActionsSheet(post) }

            if (post.goalTargetUzs > 0) {
                binding.goalProgressBox.visibility = View.VISIBLE
                val pct = post.goalPercent.coerceIn(0, 100)
                val statusTag = if (post.donationsTotalUzs >= post.goalTargetUzs) "🏆 Bajarildi!" else "$pct%"
                binding.tvGoalHeader.text = "🎯 ${post.goalTitle ?: "Maqsadli yig'im"} • $statusTag"
                binding.pbPostGoal.progress = pct
                binding.tvGoalMeta.text = "${post.donationsTotalUzs} / ${post.goalTargetUzs} so'm to'plandi"
            } else {
                binding.goalProgressBox.visibility = View.GONE
            }
            if (post.donationsTotalUzs > 0) {
                binding.tvDonationsSummary.visibility = View.VISIBLE
                val badges = post.giftBadges.joinToString(" ") { b ->
                    val cntStr = if (b.count > 1) "×${b.count}" else ""
                    "${b.emoji}$cntStr"
                }
                val giftSuffix = if (badges.isNotBlank()) " • $badges" else ""
                binding.tvDonationsSummary.text = "💎 ${post.donationsTotalUzs} so'm (${post.donationsCount} ta donat)$giftSuffix"
            } else {
                binding.tvDonationsSummary.visibility = View.GONE
            }
            binding.btnDonatePost.setOnClickListener { onDonateClick?.invoke(post) }
            binding.tvAiResult.visibility = View.GONE

            val sum = post.reactionsSummary
            fun reactLabel(key: String, emoji: String): String {
                val c = sum[key] ?: 0
                val mark = if (post.myReaction == key) "•" else ""
                return if (c > 0) "$mark$emoji $c" else emoji
            }
            binding.btnReactLike.text = reactLabel("like", "👍")
            binding.btnReactLove.text = reactLabel("love", "❤️")
            binding.btnReactFire.text = reactLabel("fire", "🔥")
            binding.btnReactLaugh.text = reactLabel("laugh", "😂")
            binding.btnReactWow.text = reactLabel("wow", "😮")

            binding.btnReactLike.setOnClickListener { onReactionClick?.invoke(post, "like") }
            binding.btnReactLove.setOnClickListener { onReactionClick?.invoke(post, "love") }
            binding.btnReactFire.setOnClickListener { onReactionClick?.invoke(post, "fire") }
            binding.btnReactLaugh.setOnClickListener { onReactionClick?.invoke(post, "laugh") }
            binding.btnReactWow.setOnClickListener { onReactionClick?.invoke(post, "wow") }

            binding.ownerActionsRow.visibility = View.GONE
            binding.btnPinPost.visibility = View.GONE
            binding.btnEditPost.visibility = View.GONE
            binding.btnDeletePost.visibility = View.GONE
            binding.btnReportPost.visibility = View.GONE

            binding.btnPinPost.setOnClickListener { onPinClick?.invoke(post) }
            binding.btnEditPost.setOnClickListener { onEditClick?.invoke(post) }
            binding.btnDeletePost.setOnClickListener { onDeleteClick?.invoke(post) }
            binding.btnReportPost.setOnClickListener { onReportClick?.invoke(post) }

            binding.tvUsername.setOnClickListener { onAuthorClick(post) }
            binding.ivAuthorAvatar.setOnClickListener { onAuthorClick(post) }
            binding.btnLike.setOnClickListener {
                it.bounceTap()
                onLikeClick(post)
            }
            binding.btnComment.setOnClickListener {
                if (post.isPaidLocked && onPaidUnlockClick != null) onPaidUnlockClick.invoke(post) else onCommentClick(post)
            }
            binding.btnRepost.setOnClickListener { onRepostClick?.invoke(post) }
            binding.btnBookmark.setOnClickListener { onBookmarkClick?.invoke(post) }
            binding.root.setOnClickListener {
                if (post.isPaidLocked && onPaidUnlockClick != null) onPaidUnlockClick.invoke(post) else onCommentClick(post)
            }
        }

        private fun triggerHeartOverlay() {
            val heart = binding.ivHeartFlash
            heart.animate().cancel()
            heart.visibility = View.VISIBLE
            heart.scaleX = 0.4f
            heart.scaleY = 0.4f
            heart.alpha = 0.95f
            heart.animate().scaleX(1.15f).scaleY(1.15f).setDuration(170L).withEndAction {
                heart.animate().alpha(0f).scaleX(0.85f).scaleY(0.85f).setDuration(300L).withEndAction {
                    heart.visibility = View.GONE
                }.start()
            }.start()
        }

        private fun openPostActionsSheet(post: Post) {
            val ctx = binding.root.context
            val actions = mutableListOf<SheetAction>()

            if (onBookmarkClick != null) {
                actions.add(
                    SheetAction(
                        "🔖",
                        if (post.isBookmarked) "Saqlanganlardan olish" else "Saqlash"
                    ) { onBookmarkClick.invoke(post) }
                )
            }
            if (!post.isPaidLocked && onAddNoteClick != null) {
                actions.add(SheetAction("📝", "Kontekst eslatma (Subtext)", "Postga qo'shimcha izoh yozish") {
                    onAddNoteClick.invoke(post)
                })
            }
            if (!post.isPaidLocked && post.content.isNotBlank() && onTranslateClick != null) {
                actions.add(SheetAction("🌐", "Tarjima qilish") { onTranslateClick.invoke(post) })
            }
            if (!post.isPaidLocked && post.content.isNotBlank() && onSummarizeClick != null) {
                actions.add(SheetAction("✨", "Qisqa xulosa (TL;DR)") { onSummarizeClick.invoke(post) })
            }
            if (!post.isPaidLocked && !post.videoPath.isNullOrBlank() && onRemixClick != null) {
                actions.add(SheetAction("🎬", "Duet / Stitch video", "Ushbu videoga javob video yozish") {
                    onRemixClick.invoke(post)
                })
            }
            if (!post.isPaidLocked && onShareCardClick != null) {
                actions.add(SheetAction("🖼", "Karta rasmi sifatida saqlash") { onShareCardClick.invoke(post) })
            }
            if (onReactionClick != null) {
                actions.add(SheetAction("😄", "Reaksiyalar", "👍 ❤️ 🔥 😂 😮") {
                    binding.postExtraToolsRow.visibility =
                        if (binding.postExtraToolsRow.visibility == View.VISIBLE) View.GONE else View.VISIBLE
                })
            }
            if (post.isOwner && post.status == "published" && onPinClick != null) {
                actions.add(SheetAction("📌", if (post.isPinned) "Qadashdan olish" else "Profilga qadash") {
                    onPinClick.invoke(post)
                })
            }
            if (post.isOwner && onEditClick != null) {
                actions.add(SheetAction("✎", "Tahrirlash") { onEditClick.invoke(post) })
            }
            if (post.isOwner && onDeleteClick != null) {
                actions.add(SheetAction("🗑", "O'chirish", isDestructive = true) { onDeleteClick.invoke(post) })
            }
            if (!post.isOwner && onReportClick != null) {
                actions.add(SheetAction("⚑", "Shikoyat qilish", isDestructive = true) { onReportClick.invoke(post) })
            }

            ctx.showModernBottomSheet("@${post.username}", post.createdAt, actions)
        }

        private fun buildRichSpannable(text: String): SpannableString {
            val spannable = SpannableString(text)
            val pattern = Pattern.compile("(\\|\\|[^|\\n]{1,300}\\|\\|)|(#[\\p{L}\\p{N}_]{2,50}|@[a-zA-Z0-9_]{3,30})")
            val matcher = pattern.matcher(text)

            while (matcher.find()) {
                val spoilerGrp = matcher.group(1)
                val tagGrp = matcher.group(2)
                if (spoilerGrp != null) {
                    val start = matcher.start(1)
                    val end = matcher.end(1)
                    var revealed = false
                    spannable.setSpan(object : ClickableSpan() {
                        override fun onClick(widget: View) {
                            revealed = !revealed
                            widget.invalidate()
                        }
                        override fun updateDrawState(ds: TextPaint) {
                            val ctx = binding.root.context
                            if (revealed) {
                                ds.bgColor = androidx.core.content.ContextCompat.getColor(ctx, R.color.brand_primary_soft)
                                ds.color = androidx.core.content.ContextCompat.getColor(ctx, R.color.text_primary)
                            } else {
                                val hidden = androidx.core.content.ContextCompat.getColor(ctx, R.color.spoiler_hidden)
                                ds.bgColor = hidden
                                ds.color = hidden
                            }
                            ds.isUnderlineText = false
                        }
                    }, start, end, Spanned.SPAN_EXCLUSIVE_EXCLUSIVE)
                    continue
                }
                val token = tagGrp ?: continue
                val start = matcher.start(2)
                val end = matcher.end(2)

                spannable.setSpan(object : ClickableSpan() {
                    override fun onClick(widget: View) {
                        if (token.startsWith("#")) {
                            onHashtagClick?.invoke(token.substring(1))
                        } else if (token.startsWith("@")) {
                            onMentionClick?.invoke(token.substring(1))
                        }
                    }

                    override fun updateDrawState(ds: TextPaint) {
                        ds.color = androidx.core.content.ContextCompat.getColor(binding.root.context, R.color.brand_primary)
                        ds.isUnderlineText = false
                    }
                }, start, end, Spanned.SPAN_EXCLUSIVE_EXCLUSIVE)
            }
            return spannable
        }
    }

    private object DiffCallback : DiffUtil.ItemCallback<Post>() {
        override fun areItemsTheSame(oldItem: Post, newItem: Post): Boolean =
            oldItem.id == newItem.id

        override fun areContentsTheSame(oldItem: Post, newItem: Post): Boolean =
            oldItem == newItem
    }
}
