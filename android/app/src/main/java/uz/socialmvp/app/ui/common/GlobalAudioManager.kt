package uz.socialmvp.app.ui.common

import android.app.Activity
import android.content.Context
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.media.MediaPlayer
import android.os.Handler
import android.os.Looper
import android.text.TextUtils
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.core.content.ContextCompat
import uz.socialmvp.app.R
import java.lang.ref.WeakReference

/**
 * Davomiy Mini-Audio Pleyer (#7): Ekranlar o'rtasida uzilmasdan audio ijro etadi
 * va barcha ulangan Activity'larda ixcham boshqaruv panelini ko'rsatadi.
 */
object GlobalAudioManager {

    private const val BAR_TAG = "MILO_MINI_AUDIO_BAR"

    private var player: MediaPlayer? = null
    private var currentUrl: String? = null
    private var currentTitle: String = "🎙 Audio"
    private var isPrepared = false
    private var isPlayingState = false

    private val handler = Handler(Looper.getMainLooper())
    private var activeBarRef: WeakReference<LinearLayout>? = null
    private var titleViewRef: WeakReference<TextView>? = null
    private var timeViewRef: WeakReference<TextView>? = null
    private var playBtnRef: WeakReference<Button>? = null

    private val tickRunnable = object : Runnable {
        override fun run() {
            syncBarUi()
            if (isPlayingState) {
                handler.postDelayed(this, 600L)
            }
        }
    }

    fun play(context: Context, url: String, title: String = "🎙 Audio") {
        if (url.isBlank()) return
        if (currentUrl == url && player != null && isPrepared) {
            togglePlayPause()
            return
        }
        release()
        currentUrl = url
        currentTitle = title
        isPrepared = false
        isPlayingState = false

        runCatching {
            player = MediaPlayer().apply {
                setDataSource(url)
                setOnPreparedListener { mp ->
                    isPrepared = true
                    mp.start()
                    isPlayingState = true
                    syncBarUi()
                    handler.removeCallbacks(tickRunnable)
                    handler.post(tickRunnable)
                }
                setOnCompletionListener {
                    isPlayingState = false
                    syncBarUi()
                    handler.removeCallbacks(tickRunnable)
                }
                prepareAsync()
            }
            if (context is Activity) {
                attachMiniBar(context)
            }
            syncBarUi()
        }.onFailure {
            Toast.makeText(context, "Audioni ijro etib bo'lmadi", Toast.LENGTH_SHORT).show()
            release()
        }
    }

    fun togglePlayPause() {
        val mp = player ?: return
        if (!isPrepared) return
        runCatching {
            if (mp.isPlaying) {
                mp.pause()
                isPlayingState = false
            } else {
                mp.start()
                isPlayingState = true
                handler.removeCallbacks(tickRunnable)
                handler.post(tickRunnable)
            }
            syncBarUi()
        }
    }

    fun seekBy(deltaMs: Int) {
        val mp = player ?: return
        if (!isPrepared) return
        runCatching {
            val next = (mp.currentPosition + deltaMs).coerceIn(0, mp.duration.coerceAtLeast(0))
            mp.seekTo(next)
            syncBarUi()
        }
    }

    fun stopAndHide() {
        release()
        activeBarRef?.get()?.visibility = View.GONE
    }

    fun release() {
        handler.removeCallbacks(tickRunnable)
        runCatching { player?.release() }
        player = null
        currentUrl = null
        isPrepared = false
        isPlayingState = false
    }

    fun attachMiniBar(activity: Activity, bottomMarginDp: Int = 68) {
        val content = activity.findViewById<ViewGroup>(android.R.id.content) ?: return
        val existing = content.findViewWithTag<LinearLayout>(BAR_TAG)
        val density = activity.resources.displayMetrics.density

        val bar = existing ?: LinearLayout(activity).apply {
            tag = BAR_TAG
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            val padH = (12 * density).toInt()
            val padV = (8 * density).toInt()
            setPadding(padH, padV, padH, padV)
            background = GradientDrawable().apply {
                shape = GradientDrawable.RECTANGLE
                cornerRadius = 16f * density
                setColor(ContextCompat.getColor(activity, R.color.card_bg))
                setStroke((1f * density).toInt(), ContextCompat.getColor(activity, R.color.divider_line))
            }
            elevation = 10f * density
            layoutParams = FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.WRAP_CONTENT
            ).apply {
                gravity = Gravity.BOTTOM
                setMargins(
                    (12 * density).toInt(),
                    0,
                    (12 * density).toInt(),
                    (bottomMarginDp * density).toInt()
                )
            }

            val infoCol = LinearLayout(activity).apply {
                orientation = LinearLayout.VERTICAL
                layoutParams = LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f)
            }
            val tvTitle = TextView(activity).apply {
                maxLines = 1
                ellipsize = TextUtils.TruncateAt.END
                textSize = 12.5f
                setTextColor(ContextCompat.getColor(activity, R.color.text_primary))
                setTypeface(typeface, android.graphics.Typeface.BOLD)
            }
            val tvTime = TextView(activity).apply {
                textSize = 11f
                setTextColor(ContextCompat.getColor(activity, R.color.text_secondary))
            }
            infoCol.addView(tvTitle)
            infoCol.addView(tvTime)
            addView(infoCol)

            fun makeCompactBtn(label: String, onClick: () -> Unit): Button = Button(activity, null, android.R.attr.borderlessButtonStyle).apply {
                text = label
                textSize = 12f
                isAllCaps = false
                minWidth = 0
                minimumWidth = 0
                minHeight = 0
                minimumHeight = 0
                val pH = (8 * density).toInt()
                val pV = (4 * density).toInt()
                setPadding(pH, pV, pH, pV)
                setTextColor(ContextCompat.getColor(activity, R.color.brand_primary))
                setOnClickListener { onClick() }
            }

            val btnBack = makeCompactBtn("-10s") { seekBy(-10_000) }
            val btnPlay = makeCompactBtn("▶") { togglePlayPause() }
            val btnFwd = makeCompactBtn("+10s") { seekBy(10_000) }
            val btnClose = makeCompactBtn("✕") { stopAndHide() }.apply {
                setTextColor(Color.parseColor("#EF4444"))
            }

            addView(btnBack)
            addView(btnPlay)
            addView(btnFwd)
            addView(btnClose)

            titleViewRef = WeakReference(tvTitle)
            timeViewRef = WeakReference(tvTime)
            playBtnRef = WeakReference(btnPlay)
            content.addView(this)
        }

        if (existing != null) {
            // Rebind child references from existing bar
            val infoCol = existing.getChildAt(0) as? LinearLayout
            titleViewRef = WeakReference(infoCol?.getChildAt(0) as? TextView)
            timeViewRef = WeakReference(infoCol?.getChildAt(1) as? TextView)
            playBtnRef = WeakReference(existing.getChildAt(2) as? Button)
        }
        activeBarRef = WeakReference(bar)
        syncBarUi()
        if (isPlayingState) {
            handler.removeCallbacks(tickRunnable)
            handler.post(tickRunnable)
        }
    }

    private fun formatMs(ms: Int): String {
        val sec = (ms / 1000).coerceAtLeast(0)
        return "${sec / 60}:${(sec % 60).toString().padStart(2, '0')}"
    }

    private fun syncBarUi() {
        val bar = activeBarRef?.get() ?: return
        if (currentUrl.isNullOrBlank()) {
            bar.visibility = View.GONE
            return
        }
        bar.visibility = View.VISIBLE
        titleViewRef?.get()?.text = currentTitle
        playBtnRef?.get()?.text = if (isPlayingState) "⏸" else "▶"
        val cur = if (isPrepared) (runCatching { player?.currentPosition }.getOrNull() ?: 0) else 0
        val dur = if (isPrepared) (runCatching { player?.duration }.getOrNull() ?: 0) else 0
        timeViewRef?.get()?.text = if (dur > 0) "${formatMs(cur)} / ${formatMs(dur)}" else "Yuklanmoqda..."
    }
}
