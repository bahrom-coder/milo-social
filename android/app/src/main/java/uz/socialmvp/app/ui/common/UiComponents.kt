package uz.socialmvp.app.ui.common

import android.app.Dialog
import android.content.Context
import android.graphics.Color
import android.graphics.drawable.ColorDrawable
import android.graphics.drawable.GradientDrawable
import android.net.Uri
import android.util.TypedValue
import android.view.Gravity
import android.view.HapticFeedbackConstants
import android.view.MotionEvent
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.core.content.ContextCompat
import coil.load
import coil.transform.CircleCropTransformation
import com.google.android.material.bottomsheet.BottomSheetDialog
import uz.socialmvp.app.R
import uz.socialmvp.app.data.model.StoryGroupDto

data class SheetAction(
    val icon: String = "",
    val title: String,
    val subtitle: String? = null,
    val isDestructive: Boolean = false,
    val onClick: () -> Unit
)

/** Triggers subtle scale bounce + haptic feedback on interactive taps. */
fun View.bounceTap() {
    runCatching { performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY) }
    animate().cancel()
    animate().scaleX(1.2f).scaleY(1.2f).setDuration(90L).withEndAction {
        animate().scaleX(1f).scaleY(1f).setDuration(120L).start()
    }.start()
}

private fun dp(context: Context, value: Int): Int =
    (value * context.resources.displayMetrics.density).toInt()

/** Presents a rounded Instagram/Telegram style action sheet instead of plain AlertDialog lists. */
fun Context.showModernBottomSheet(
    title: String,
    subtitle: String? = null,
    actions: List<SheetAction>
) {
    if (actions.isEmpty()) return
    val dialog = BottomSheetDialog(this)
    val textPrimary = ContextCompat.getColor(this, R.color.text_primary)
    val textSecondary = ContextCompat.getColor(this, R.color.text_secondary)
    val redColor = ContextCompat.getColor(this, R.color.badge_red)
    val dividerColor = ContextCompat.getColor(this, R.color.divider_line)

    val root = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        setBackgroundResource(R.drawable.bg_bottom_sheet)
        setPadding(0, dp(this@showModernBottomSheet, 10), 0, dp(this@showModernBottomSheet, 16))
    }

    val handle = View(this).apply {
        setBackgroundResource(R.drawable.bg_sheet_handle)
        layoutParams = LinearLayout.LayoutParams(dp(this@showModernBottomSheet, 38), dp(this@showModernBottomSheet, 4)).apply {
            gravity = Gravity.CENTER_HORIZONTAL
            bottomMargin = dp(this@showModernBottomSheet, 12)
        }
    }
    root.addView(handle)

    val header = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(dp(this@showModernBottomSheet, 18), 0, dp(this@showModernBottomSheet, 18), dp(this@showModernBottomSheet, 10))
    }
    header.addView(TextView(this).apply {
        text = title
        textSize = 16.5f
        setTextColor(textPrimary)
        setTypeface(typeface, android.graphics.Typeface.BOLD)
    })
    if (!subtitle.isNullOrBlank()) {
        header.addView(TextView(this).apply {
            text = subtitle
            textSize = 12.5f
            setTextColor(textSecondary)
            setPadding(0, dp(this@showModernBottomSheet, 2), 0, 0)
        })
    }
    root.addView(header)

    root.addView(View(this).apply {
        setBackgroundColor(dividerColor)
        layoutParams = LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(this@showModernBottomSheet, 1))
    })

    val listWrap = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
    val selectableAttr = TypedValue()
    theme.resolveAttribute(android.R.attr.selectableItemBackground, selectableAttr, true)

    actions.forEach { act ->
        val row = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            isClickable = true
            isFocusable = true
            if (selectableAttr.resourceId != 0) setBackgroundResource(selectableAttr.resourceId)
            minimumHeight = dp(this@showModernBottomSheet, 50)
            setPadding(dp(this@showModernBottomSheet, 16), dp(this@showModernBottomSheet, 10), dp(this@showModernBottomSheet, 16), dp(this@showModernBottomSheet, 10))
            setOnClickListener {
                dialog.dismiss()
                act.onClick()
            }
        }
        if (act.icon.isNotBlank()) {
            row.addView(TextView(this).apply {
                text = act.icon
                textSize = 16f
                gravity = Gravity.CENTER
                setBackgroundResource(R.drawable.bg_circle_soft)
                layoutParams = LinearLayout.LayoutParams(dp(this@showModernBottomSheet, 36), dp(this@showModernBottomSheet, 36)).apply {
                    marginEnd = dp(this@showModernBottomSheet, 12)
                }
            })
        }
        val textCol = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            layoutParams = LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f)
        }
        textCol.addView(TextView(this).apply {
            text = act.title
            textSize = 15f
            setTextColor(if (act.isDestructive) redColor else textPrimary)
            setTypeface(typeface, android.graphics.Typeface.BOLD)
        })
        if (!act.subtitle.isNullOrBlank()) {
            textCol.addView(TextView(this).apply {
                text = act.subtitle
                textSize = 12f
                setTextColor(textSecondary)
            })
        }
        row.addView(textCol)
        listWrap.addView(row)
    }

    val scroller = ScrollView(this).apply { addView(listWrap) }
    root.addView(scroller)

    dialog.setContentView(root)
    (root.parent as? View)?.setBackgroundColor(Color.TRANSPARENT)
    dialog.show()
}

/** Displays a full-screen dark photo lightbox for post, chat, and avatar images. */
fun Context.showFullscreenImageViewer(imageUrl: String, caption: String? = null) {
    if (imageUrl.isBlank()) return
    val dialog = Dialog(this, android.R.style.Theme_Black_NoTitleBar_Fullscreen)
    dialog.window?.setBackgroundDrawable(ColorDrawable(Color.BLACK))

    val root = FrameLayout(this).apply {
        setBackgroundColor(Color.BLACK)
        layoutParams = ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
    }

    val iv = ImageView(this).apply {
        layoutParams = FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
        scaleType = ImageView.ScaleType.FIT_CENTER
        load(imageUrl) { crossfade(true) }
        setOnClickListener { dialog.dismiss() }
    }
    root.addView(iv)

    val closeBtn = TextView(this).apply {
        text = "✕"
        textSize = 17f
        setTextColor(Color.WHITE)
        gravity = Gravity.CENTER
        background = GradientDrawable().apply {
            shape = GradientDrawable.OVAL
            setColor(0x88000000.toInt())
        }
        layoutParams = FrameLayout.LayoutParams(dp(this@showFullscreenImageViewer, 40), dp(this@showFullscreenImageViewer, 40)).apply {
            gravity = Gravity.TOP or Gravity.END
            topMargin = dp(this@showFullscreenImageViewer, 18)
            marginEnd = dp(this@showFullscreenImageViewer, 16)
        }
        setOnClickListener { dialog.dismiss() }
    }
    root.addView(closeBtn)

    if (!caption.isNullOrBlank()) {
        val capView = TextView(this).apply {
            text = caption
            textSize = 13.5f
            setTextColor(Color.WHITE)
            setBackgroundColor(0x88000000.toInt())
            setPadding(dp(this@showFullscreenImageViewer, 16), dp(this@showFullscreenImageViewer, 12), dp(this@showFullscreenImageViewer, 16), dp(this@showFullscreenImageViewer, 18))
            layoutParams = FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT).apply {
                gravity = Gravity.BOTTOM
            }
        }
        root.addView(capView)
    }

    dialog.setContentView(root)
    dialog.show()
}

/** Shows a full-screen Instagram-style multi-slide Story viewer with reactions, reply, and viewers list. */
fun Context.showStoryViewerDialog(
    group: StoryGroupDto,
    resolveUrl: (String?) -> String,
    onViewed: (Int) -> Unit,
    onDelete: (Int) -> Unit,
    onReact: ((Int, String, (String?) -> Unit) -> Unit)? = null,
    onReply: ((Int, String) -> Unit)? = null,
    onShowViewers: ((Int) -> Unit)? = null
) {
    val stories = group.stories
    if (stories.isEmpty()) return

    var index = stories.indexOfFirst { !it.isViewed }.coerceAtLeast(0)
    val dialog = Dialog(this, android.R.style.Theme_Black_NoTitleBar_Fullscreen)
    dialog.window?.setBackgroundDrawable(ColorDrawable(Color.BLACK))

    val root = FrameLayout(this).apply {
        setBackgroundColor(Color.BLACK)
        layoutParams = ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
    }

    val bgCanvas = FrameLayout(this).apply {
        layoutParams = FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
    }
    val ivStoryImg = ImageView(this).apply {
        layoutParams = FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
        scaleType = ImageView.ScaleType.FIT_CENTER
        visibility = View.GONE
    }
    val tvStoryBody = TextView(this).apply {
        textSize = 22f
        setTextColor(Color.WHITE)
        gravity = Gravity.CENTER
        setTypeface(typeface, android.graphics.Typeface.BOLD)
        setPadding(dp(this@showStoryViewerDialog, 28), dp(this@showStoryViewerDialog, 64), dp(this@showStoryViewerDialog, 28), dp(this@showStoryViewerDialog, 64))
        layoutParams = FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT).apply {
            gravity = Gravity.CENTER
        }
    }
    bgCanvas.addView(ivStoryImg)
    bgCanvas.addView(tvStoryBody)
    root.addView(bgCanvas)

    val topChrome = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        background = GradientDrawable(
            GradientDrawable.Orientation.TOP_BOTTOM,
            intArrayOf(0x99000000.toInt(), Color.TRANSPARENT)
        )
        setPadding(dp(this@showStoryViewerDialog, 12), dp(this@showStoryViewerDialog, 14), dp(this@showStoryViewerDialog, 12), dp(this@showStoryViewerDialog, 20))
        layoutParams = FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT).apply {
            gravity = Gravity.TOP
        }
    }

    val segmentsRow = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        layoutParams = LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(this@showStoryViewerDialog, 3)).apply {
            bottomMargin = dp(this@showStoryViewerDialog, 10)
        }
    }
    val segments = stories.mapIndexed { idx, _ ->
        View(this).apply {
            layoutParams = LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.MATCH_PARENT, 1f).apply {
                if (idx < stories.lastIndex) marginEnd = dp(this@showStoryViewerDialog, 4)
            }
        }.also { segmentsRow.addView(it) }
    }
    topChrome.addView(segmentsRow)

    val headerRow = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        gravity = Gravity.CENTER_VERTICAL
    }
    val ivAvatar = ImageView(this).apply {
        layoutParams = LinearLayout.LayoutParams(dp(this@showStoryViewerDialog, 36), dp(this@showStoryViewerDialog, 36)).apply {
            marginEnd = dp(this@showStoryViewerDialog, 10)
        }
        scaleType = ImageView.ScaleType.CENTER_CROP
        val avUrl = resolveUrl(group.avatarPath)
        if (avUrl.isNotEmpty()) {
            load(avUrl) {
                transformations(CircleCropTransformation())
                placeholder(R.drawable.ic_avatar_default)
                error(R.drawable.ic_avatar_default)
            }
        } else {
            setImageResource(R.drawable.ic_avatar_default)
        }
    }
    val userMetaCol = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        layoutParams = LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f)
    }
    val tvUser = TextView(this).apply {
        text = "@${group.username}"
        textSize = 14.5f
        setTextColor(Color.WHITE)
        setTypeface(typeface, android.graphics.Typeface.BOLD)
    }
    val tvMeta = TextView(this).apply {
        textSize = 11.5f
        setTextColor(0xDDF1F5F9.toInt())
    }
    userMetaCol.addView(tvUser)
    userMetaCol.addView(tvMeta)

    val btnDelete = TextView(this).apply {
        text = "🗑"
        textSize = 16f
        gravity = Gravity.CENTER
        layoutParams = LinearLayout.LayoutParams(dp(this@showStoryViewerDialog, 36), dp(this@showStoryViewerDialog, 36)).apply {
            marginEnd = dp(this@showStoryViewerDialog, 6)
        }
        visibility = View.GONE
    }
    val btnClose = TextView(this).apply {
        text = "✕"
        textSize = 18f
        setTextColor(Color.WHITE)
        gravity = Gravity.CENTER
        layoutParams = LinearLayout.LayoutParams(dp(this@showStoryViewerDialog, 36), dp(this@showStoryViewerDialog, 36))
        setOnClickListener { dialog.dismiss() }
    }

    headerRow.addView(ivAvatar)
    headerRow.addView(userMetaCol)
    headerRow.addView(btnDelete)
    headerRow.addView(btnClose)
    topChrome.addView(headerRow)
    root.addView(topChrome)

    val bottomChrome = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        background = GradientDrawable(
            GradientDrawable.Orientation.TOP_BOTTOM,
            intArrayOf(0x33000000.toInt(), 0xCC000000.toInt())
        )
        setPadding(dp(this@showStoryViewerDialog, 14), dp(this@showStoryViewerDialog, 10), dp(this@showStoryViewerDialog, 14), dp(this@showStoryViewerDialog, 18))
        layoutParams = FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT).apply {
            gravity = Gravity.BOTTOM
        }
        isClickable = true
    }

    val emojiRow = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        gravity = Gravity.CENTER_VERTICAL
        setPadding(0, 0, 0, dp(this@showStoryViewerDialog, 10))
    }
    val emojis = listOf("❤️", "🔥", "😂", "👏", "😮")
    val emojiButtons = mutableListOf<Pair<String, TextView>>()
    val activeReactionsMap = mutableMapOf<Int, String?>().apply {
        stories.forEach { put(it.id, it.myReaction) }
    }

    fun updateEmojiStates(storyId: Int) {
        val mine = activeReactionsMap[storyId]
        emojiButtons.forEach { (em, tv) ->
            val selected = (mine == em)
            tv.background = GradientDrawable().apply {
                shape = GradientDrawable.OVAL
                setColor(if (selected) 0xCC2563EB.toInt() else 0x44FFFFFF.toInt())
            }
            tv.scaleX = if (selected) 1.12f else 1f
            tv.scaleY = if (selected) 1.12f else 1f
        }
    }

    emojis.forEach { em ->
        val btn = TextView(this).apply {
            text = em
            textSize = 18f
            gravity = Gravity.CENTER
            layoutParams = LinearLayout.LayoutParams(dp(this@showStoryViewerDialog, 40), dp(this@showStoryViewerDialog, 40)).apply {
                marginEnd = dp(this@showStoryViewerDialog, 8)
            }
        }
        emojiButtons.add(em to btn)
        emojiRow.addView(btn)
    }

    val replyRow = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        gravity = Gravity.CENTER_VERTICAL
    }
    val etReply = EditText(this).apply {
        hint = "Storyga javob yozish..."
        setHintTextColor(0xAAFFFFFF.toInt())
        setTextColor(Color.WHITE)
        textSize = 14f
        maxLines = 2
        background = GradientDrawable().apply {
            cornerRadius = dp(this@showStoryViewerDialog, 20).toFloat()
            setColor(0x33FFFFFF.toInt())
            setStroke(dp(this@showStoryViewerDialog, 1), 0x55FFFFFF.toInt())
        }
        setPadding(dp(this@showStoryViewerDialog, 16), dp(this@showStoryViewerDialog, 10), dp(this@showStoryViewerDialog, 16), dp(this@showStoryViewerDialog, 10))
        layoutParams = LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f).apply {
            marginEnd = dp(this@showStoryViewerDialog, 8)
        }
    }
    val btnSendReply = TextView(this).apply {
        text = "➤"
        textSize = 17f
        setTextColor(Color.WHITE)
        gravity = Gravity.CENTER
        background = GradientDrawable().apply {
            shape = GradientDrawable.OVAL
            setColor(0xFF007AFF.toInt())
        }
        layoutParams = LinearLayout.LayoutParams(dp(this@showStoryViewerDialog, 40), dp(this@showStoryViewerDialog, 40))
    }
    replyRow.addView(etReply)
    replyRow.addView(btnSendReply)

    bottomChrome.addView(emojiRow)
    bottomChrome.addView(replyRow)
    root.addView(bottomChrome)

    fun bindSlide() {
        val story = stories[index]
        onViewed(story.id)
        segments.forEachIndexed { i, v ->
            v.setBackgroundColor(when {
                i < index -> 0xDDFFFFFF.toInt()
                i == index -> Color.WHITE
                else -> 0x44FFFFFF
            })
        }
        tvMeta.text = if (story.isOwner) {
            "👁 ${story.viewsCount} ko'rildi (batafsil)  •  ${story.createdAt}"
        } else {
            "👁 ${story.viewsCount}  •  ${story.createdAt}"
        }
        if (story.isOwner && onShowViewers != null) {
            tvMeta.setOnClickListener { onShowViewers(story.id) }
        } else {
            tvMeta.setOnClickListener(null)
        }

        if (story.isOwner) {
            btnDelete.visibility = View.VISIBLE
            btnDelete.setOnClickListener {
                dialog.dismiss()
                onDelete(story.id)
            }
            replyRow.visibility = View.GONE
        } else {
            btnDelete.visibility = View.GONE
            replyRow.visibility = if (onReply != null) View.VISIBLE else View.GONE
        }

        emojiRow.visibility = if (onReact != null) View.VISIBLE else View.GONE
        updateEmojiStates(story.id)
        emojiButtons.forEach { (em, tv) ->
            tv.setOnClickListener { view ->
                view.bounceTap()
                onReact?.invoke(story.id, em) { updatedReaction ->
                    activeReactionsMap[story.id] = updatedReaction
                    updateEmojiStates(story.id)
                }
            }
        }
        btnSendReply.setOnClickListener {
            val txt = etReply.text.toString().trim()
            if (txt.isEmpty()) {
                Toast.makeText(this, "Javob matnini kiriting", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            it.bounceTap()
            etReply.text?.clear()
            onReply?.invoke(story.id, txt)
        }

        val imgUrl = resolveUrl(story.imagePath)
        if (imgUrl.isNotEmpty()) {
            bgCanvas.setBackgroundColor(Color.BLACK)
            ivStoryImg.visibility = View.VISIBLE
            ivStoryImg.load(imgUrl) { crossfade(true) }
            val lp = tvStoryBody.layoutParams as FrameLayout.LayoutParams
            lp.gravity = Gravity.BOTTOM
            lp.bottomMargin = dp(this, 108)
            tvStoryBody.layoutParams = lp
            tvStoryBody.textSize = 15.5f
            tvStoryBody.setBackgroundColor(0x88000000.toInt())
            tvStoryBody.setPadding(dp(this, 18), dp(this, 12), dp(this, 18), dp(this, 14))
            tvStoryBody.text = story.textContent.orEmpty()
            tvStoryBody.visibility = if (story.textContent.isNullOrBlank()) View.GONE else View.VISIBLE
        } else {
            ivStoryImg.visibility = View.GONE
            val parsedBg = runCatching { Color.parseColor(story.bgColor.ifBlank { "#2563EB" }) }.getOrDefault(0xFF2563EB.toInt())
            bgCanvas.background = GradientDrawable(
                GradientDrawable.Orientation.TL_BR,
                intArrayOf(parsedBg, 0xFF0F172A.toInt())
            )
            val lp = tvStoryBody.layoutParams as FrameLayout.LayoutParams
            lp.gravity = Gravity.CENTER
            lp.bottomMargin = 0
            tvStoryBody.layoutParams = lp
            tvStoryBody.textSize = 22f
            tvStoryBody.background = null
            tvStoryBody.setPadding(dp(this, 28), dp(this, 64), dp(this, 28), dp(this, 96))
            tvStoryBody.text = story.textContent.orEmpty().ifBlank { "Story" }
            tvStoryBody.visibility = View.VISIBLE
        }
    }

    bgCanvas.setOnTouchListener { v, event ->
        if (event.action == MotionEvent.ACTION_UP) {
            val leftZone = v.width * 0.32f
            if (event.x < leftZone) {
                if (index > 0) {
                    index -= 1
                    bindSlide()
                }
            } else {
                if (index < stories.lastIndex) {
                    index += 1
                    bindSlide()
                } else {
                    dialog.dismiss()
                }
            }
            true
        } else {
            event.action == MotionEvent.ACTION_DOWN
        }
    }

    bindSlide()
    dialog.setContentView(root)
    dialog.show()
}

/** Plays any post/clip video inside an in-app Media3 ExoPlayer fullscreen modal. */
@androidx.annotation.OptIn(androidx.media3.common.util.UnstableApi::class)
fun Context.showFullscreenVideoPlayer(videoUrl: String) {
    val clean = videoUrl.trim()
    if (clean.isEmpty()) return

    val dialog = Dialog(this, android.R.style.Theme_Black_NoTitleBar_Fullscreen)
    val root = FrameLayout(this).apply {
        setBackgroundColor(Color.BLACK)
        layoutParams = ViewGroup.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.MATCH_PARENT
        )
    }

    val playerView = androidx.media3.ui.PlayerView(this).apply {
        useController = true
        layoutParams = FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.MATCH_PARENT
        )
    }
    root.addView(playerView)

    val player = androidx.media3.exoplayer.ExoPlayer.Builder(this).build().apply {
        setMediaItem(androidx.media3.common.MediaItem.fromUri(Uri.parse(clean)))
        prepare()
        playWhenReady = true
    }
    playerView.player = player

    val btnClose = TextView(this).apply {
        text = "✕"
        textSize = 18f
        setTextColor(Color.WHITE)
        gravity = Gravity.CENTER
        background = GradientDrawable().apply {
            shape = GradientDrawable.OVAL
            setColor(0x88000000.toInt())
        }
        layoutParams = FrameLayout.LayoutParams(dp(this@showFullscreenVideoPlayer, 40), dp(this@showFullscreenVideoPlayer, 40)).apply {
            gravity = Gravity.TOP or Gravity.END
            topMargin = dp(this@showFullscreenVideoPlayer, 20)
            marginEnd = dp(this@showFullscreenVideoPlayer, 18)
        }
        setOnClickListener { dialog.dismiss() }
    }
    root.addView(btnClose)

    dialog.setOnDismissListener {
        runCatching {
            playerView.player = null
            player.release()
        }
    }
    dialog.setContentView(root)
    dialog.show()
}
