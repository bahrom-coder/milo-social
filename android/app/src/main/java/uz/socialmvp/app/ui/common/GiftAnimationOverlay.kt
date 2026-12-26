package uz.socialmvp.app.ui.common

import android.animation.Animator
import android.animation.AnimatorListenerAdapter
import android.app.Activity
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.view.animation.DecelerateInterpolator
import android.view.animation.OvershootInterpolator
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import coil.load
import kotlin.random.Random

/**
 * Displays a non-blocking celebration overlay with an animated GIF gift sticker
 * (decoded via Coil GIF/ImageDecoder in MiloApplication) and rising floating emoji particles.
 */
fun Activity.showGiftCelebration(
    gifUrl: String?,
    emoji: String,
    title: String,
    subtitle: String
) {
    if (isFinishing || isDestroyed) return
    val root = findViewById<ViewGroup>(android.R.id.content) ?: return
    val density = resources.displayMetrics.density
    fun px(dp: Int): Int = (dp * density).toInt()

    // Remove previous gift banner cleanly so bursts stay snappy and readable
    root.findViewWithTag<View>("gift_fx_overlay")?.let { existing ->
        runCatching { root.removeView(existing) }
    }

    val overlay = FrameLayout(this).apply {
        tag = "gift_fx_overlay"
        isClickable = false
        isFocusable = false
        layoutParams = FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.MATCH_PARENT
        )
    }

    val card = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        gravity = Gravity.CENTER_VERTICAL
        setPadding(px(14), px(10), px(18), px(10))
        background = GradientDrawable(
            GradientDrawable.Orientation.LEFT_RIGHT,
            intArrayOf(0xEB111827.toInt(), 0xEB1E293B.toInt())
        ).apply {
            cornerRadius = px(22).toFloat()
            setStroke(px(1), 0x55FBBF24)
        }
        elevation = px(12).toFloat()
        layoutParams = FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.WRAP_CONTENT,
            ViewGroup.LayoutParams.WRAP_CONTENT,
            Gravity.TOP or Gravity.CENTER_HORIZONTAL
        ).apply {
            topMargin = px(76)
            marginStart = px(16)
            marginEnd = px(16)
        }
        alpha = 0f
        scaleX = 0.78f
        scaleY = 0.78f
    }

    val cleanGif = gifUrl?.trim().orEmpty()
    val visualBox = FrameLayout(this).apply {
        layoutParams = LinearLayout.LayoutParams(px(54), px(54)).apply {
            marginEnd = px(12)
        }
    }
    val fallbackEmoji = TextView(this).apply {
        text = emoji.ifBlank { "🎁" }
        textSize = 30f
        gravity = Gravity.CENTER
        layoutParams = FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.MATCH_PARENT
        )
    }
    visualBox.addView(fallbackEmoji)

    if (cleanGif.isNotEmpty()) {
        val ivGif = ImageView(this).apply {
            scaleType = ImageView.ScaleType.FIT_CENTER
            layoutParams = FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT
            )
            load(cleanGif) {
                crossfade(false)
                listener(
                    onSuccess = { _, _ -> fallbackEmoji.visibility = View.GONE },
                    onError = { _, _ -> fallbackEmoji.visibility = View.VISIBLE }
                )
            }
        }
        visualBox.addView(ivGif)
    }
    card.addView(visualBox)

    val textCol = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        layoutParams = LinearLayout.LayoutParams(
            ViewGroup.LayoutParams.WRAP_CONTENT,
            ViewGroup.LayoutParams.WRAP_CONTENT
        )
    }
    textCol.addView(TextView(this).apply {
        text = title
        textSize = 14.5f
        setTextColor(Color.WHITE)
        setTypeface(typeface, Typeface.BOLD)
        maxLines = 2
    })
    if (subtitle.isNotBlank()) {
        textCol.addView(TextView(this).apply {
            text = subtitle
            textSize = 12f
            setTextColor(0xFFFDE68A.toInt())
            maxLines = 2
            setPadding(0, px(2), 0, 0)
        })
    }
    card.addView(textCol)
    overlay.addView(card)

    val screenW = resources.displayMetrics.widthPixels.coerceAtLeast(px(320))
    val screenH = resources.displayMetrics.heightPixels.coerceAtLeast(px(560))
    val displayEmoji = emoji.ifBlank { "🎁" }
    val partyPool = listOf(displayEmoji, displayEmoji, "✨", "🎉", "💫", displayEmoji)

    repeat(12) { idx ->
        val particle = TextView(this).apply {
            text = partyPool[idx % partyPool.size]
            textSize = Random.nextInt(22, 33).toFloat()
            layoutParams = FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT,
                ViewGroup.LayoutParams.WRAP_CONTENT
            )
            x = Random.nextInt(px(20), (screenW - px(52)).coerceAtLeast(px(60))).toFloat()
            y = (screenH - px(90) - Random.nextInt(0, px(90))).toFloat()
            alpha = 0f
        }
        overlay.addView(particle)
        val driftY = -px(Random.nextInt(320, 560)).toFloat()
        val driftX = px(Random.nextInt(-55, 55)).toFloat()
        val startDelay = (idx * 70L)
        particle.animate()
            .alpha(1f)
            .setStartDelay(startDelay)
            .setDuration(180L)
            .withEndAction {
                particle.animate()
                    .translationYBy(driftY)
                    .translationXBy(driftX)
                    .rotation(Random.nextInt(-35, 35).toFloat())
                    .alpha(0f)
                    .setDuration(Random.nextLong(1450L, 2100L))
                    .setInterpolator(DecelerateInterpolator())
                    .start()
            }
            .start()
    }

    root.addView(overlay)

    card.animate()
        .alpha(1f)
        .scaleX(1f)
        .scaleY(1f)
        .setDuration(320L)
        .setInterpolator(OvershootInterpolator(1.2f))
        .withEndAction {
            card.postDelayed({
                card.animate()
                    .alpha(0f)
                    .translationYBy(-px(24).toFloat())
                    .setDuration(360L)
                    .setListener(object : AnimatorListenerAdapter() {
                        override fun onAnimationEnd(animation: Animator) {
                            runCatching { root.removeView(overlay) }
                        }
                    })
                    .start()
            }, 2350L)
        }
        .start()
}
