package uz.socialmvp.app.ui.shop

import android.graphics.drawable.GradientDrawable
import android.view.View

/** Visual styling helper for Coin Shop avatar frames and profile badges. */
object ShopStyleHelper {

    fun badgeEmoji(code: String?): String = when (code?.trim()) {
        "badge_star" -> "⭐"
        "badge_bolt" -> "⚡"
        "badge_trophy" -> "🏆"
        "badge_crown" -> "👑"
        else -> ""
    }

    fun badgeTitle(code: String?): String = when (code?.trim()) {
        "badge_star" -> "Yulduz"
        "badge_bolt" -> "Chaqmoq"
        "badge_trophy" -> "Kubok"
        "badge_crown" -> "Toj"
        else -> ""
    }

    fun frameColors(code: String?): IntArray? = when (code?.trim()) {
        "frame_gold" -> intArrayOf(0xFFF59E0B.toInt(), 0xFFFDE047.toInt(), 0xFFD97706.toInt())
        "frame_neon" -> intArrayOf(0xFF06B6D4.toInt(), 0xFF3B82F6.toInt(), 0xFFA855F7.toInt())
        "frame_fire" -> intArrayOf(0xFFEF4444.toInt(), 0xFFF97316.toInt(), 0xFFFACC15.toInt())
        "frame_royal" -> intArrayOf(0xFF6366F1.toInt(), 0xFFEC4899.toInt(), 0xFF8B5CF6.toInt())
        else -> null
    }

    /** Applies an equipped circular gradient ring around an avatar View, or clears it if none. */
    fun applyAvatarFrame(avatarView: View, frameCode: String?, borderDp: Int = 3) {
        val colors = frameColors(frameCode)
        if (colors == null) {
            avatarView.background = null
            avatarView.setPadding(0, 0, 0, 0)
            return
        }
        val pad = (borderDp * avatarView.resources.displayMetrics.density).toInt().coerceAtLeast(2)
        val drawable = GradientDrawable(GradientDrawable.Orientation.TL_BR, colors).apply {
            shape = GradientDrawable.OVAL
        }
        avatarView.background = drawable
        avatarView.setPadding(pad, pad, pad, pad)
    }

    /** Maps gift slug/emoji to bundled server GIF asset path (`assets/gifts/<code>.gif`). */
    fun giftGifAssetPath(giftCodeOrEmoji: String?): String {
        val raw = giftCodeOrEmoji?.trim()?.lowercase().orEmpty()
        val slug = when {
            raw.contains("rose") || raw.contains("🌹") || raw.contains("atirgul") -> "rose"
            raw.contains("coffee") || raw.contains("☕") || raw.contains("kofe") -> "coffee"
            raw.contains("heart") || raw.contains("❤") || raw.contains("💖") || raw.contains("yurak") -> "heart"
            raw.contains("fire") || raw.contains("🔥") || raw.contains("olov") -> "fire"
            raw.contains("confetti") || raw.contains("🎉") || raw.contains("bayram") || raw.contains("clap") || raw.contains("qoyil") -> "confetti"
            raw.contains("rocket") || raw.contains("🚀") || raw.contains("raketa") -> "rocket"
            raw.contains("trophy") || raw.contains("🏆") || raw.contains("kubok") -> "trophy"
            raw.contains("crown") || raw.contains("👑") || raw.contains("toj") -> "crown"
            else -> ""
        }
        return if (slug.isNotEmpty()) "assets/gifts/$slug.gif" else ""
    }
}
