package uz.socialmvp.app.data.local

import android.content.Context
import android.content.SharedPreferences
import uz.socialmvp.app.BuildConfig

class TokenManager(context: Context) {

    private val prefs: SharedPreferences =
        context.applicationContext.getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE)

    fun saveSession(
        token: String,
        userId: Int,
        username: String,
        email: String,
        avatarPath: String? = null,
        role: String = "user"
    ) {
        prefs.edit()
            .putString(KEY_TOKEN, token)
            .putInt(KEY_USER_ID, userId)
            .putString(KEY_USERNAME, username)
            .putString(KEY_EMAIL, email)
            .putString(KEY_AVATAR, avatarPath)
            .putString(KEY_ROLE, role)
            .apply()
    }

    fun saveRole(role: String) {
        prefs.edit().putString(KEY_ROLE, role).apply()
    }

    fun getRole(): String = prefs.getString(KEY_ROLE, "user") ?: "user"

    fun getToken(): String? = prefs.getString(KEY_TOKEN, null)

    fun getUsername(): String? = prefs.getString(KEY_USERNAME, null)

    fun getAvatarPath(): String? = prefs.getString(KEY_AVATAR, null)

    fun saveAvatarPath(path: String?) {
        prefs.edit().putString(KEY_AVATAR, path).apply()
    }

    fun getUserId(): Int = prefs.getInt(KEY_USER_ID, 0)

    fun isLoggedIn(): Boolean = !getToken().isNullOrBlank()

    fun isDarkMode(): Boolean = prefs.getBoolean(KEY_DARK_MODE, false)

    fun setDarkMode(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_DARK_MODE, enabled).apply()
    }

    fun saveFcmToken(fcmToken: String) {
        prefs.edit().putString(KEY_FCM_TOKEN, fcmToken).apply()
    }

    fun getFcmToken(): String? = prefs.getString(KEY_FCM_TOKEN, null)

    fun getLanguage(): String = prefs.getString(KEY_LANG, "uz") ?: "uz"

    fun setLanguage(lang: String) {
        prefs.edit().putString(KEY_LANG, lang).apply()
    }

    fun getServerUrl(): String {
        val saved = prefs.getString(KEY_SERVER_URL, null)
        return normalizeServerUrl(saved ?: BuildConfig.DEFAULT_BASE_URL)
    }

    fun setServerUrl(url: String): String {
        val normalized = normalizeServerUrl(url)
        prefs.edit().putString(KEY_SERVER_URL, normalized).apply()
        return normalized
    }

    fun getAppName(): String =
        prefs.getString(KEY_APP_NAME, "Milo")?.takeIf { it.isNotBlank() } ?: "Milo"

    fun setAppName(name: String) {
        val clean = name.trim()
        if (clean.isNotEmpty()) {
            prefs.edit().putString(KEY_APP_NAME, clean).apply()
        }
    }

    fun getAppTagline(): String =
        prefs.getString(KEY_APP_TAGLINE, "One World. One Connection").orEmpty()

    fun setAppTagline(tagline: String) {
        prefs.edit().putString(KEY_APP_TAGLINE, tagline.trim()).apply()
    }

    fun isAppLockEnabled(): Boolean =
        !prefs.getString(KEY_APP_LOCK_PIN_HASH, null).isNullOrBlank()

    fun setAppLockPin(pin: String) {
        val clean = pin.trim()
        require(clean.length == 4 && clean.all { it.isDigit() }) { "4 raqamli PIN kiriting" }
        prefs.edit().putString(KEY_APP_LOCK_PIN_HASH, sha256(clean)).apply()
    }

    fun verifyAppLockPin(pin: String): Boolean {
        val stored = prefs.getString(KEY_APP_LOCK_PIN_HASH, null) ?: return false
        return stored == sha256(pin.trim())
    }

    fun clearAppLock() {
        prefs.edit()
            .remove(KEY_APP_LOCK_PIN_HASH)
            .putBoolean(KEY_APP_LOCK_BIO, false)
            .apply()
    }

    fun isBiometricEnabled(): Boolean =
        isAppLockEnabled() && prefs.getBoolean(KEY_APP_LOCK_BIO, false)

    fun setBiometricEnabled(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_APP_LOCK_BIO, enabled).apply()
    }

    fun getEquippedFrame(): String = prefs.getString(KEY_EQUIPPED_FRAME, "") ?: ""
    fun setEquippedFrame(code: String?) {
        prefs.edit().putString(KEY_EQUIPPED_FRAME, code?.trim().orEmpty()).apply()
    }

    fun getEquippedBadge(): String = prefs.getString(KEY_EQUIPPED_BADGE, "") ?: ""
    fun setEquippedBadge(code: String?) {
        prefs.edit().putString(KEY_EQUIPPED_BADGE, code?.trim().orEmpty()).apply()
    }

    private fun sha256(input: String): String {
        val bytes = java.security.MessageDigest.getInstance("SHA-256")
            .digest(input.toByteArray(Charsets.UTF_8))
        return bytes.joinToString("") { "%02x".format(it) }
    }

    fun clearSession() {
        val dark = isDarkMode()
        val fcm = getFcmToken()
        val lang = getLanguage()
        val server = getServerUrl()
        val appName = getAppName()
        val appTagline = getAppTagline()
        prefs.edit()
            .clear()
            .putBoolean(KEY_DARK_MODE, dark)
            .putString(KEY_FCM_TOKEN, fcm)
            .putString(KEY_LANG, lang)
            .putString(KEY_SERVER_URL, server)
            .putString(KEY_APP_NAME, appName)
            .putString(KEY_APP_TAGLINE, appTagline)
            .apply()
    }

    companion object {
        private const val PREFS_NAME = "social_mvp_prefs"
        private const val KEY_TOKEN = "auth_token"
        private const val KEY_USER_ID = "user_id"
        private const val KEY_USERNAME = "username"
        private const val KEY_EMAIL = "email"
        private const val KEY_AVATAR = "avatar_path"
        private const val KEY_ROLE = "user_role"
        private const val KEY_DARK_MODE = "dark_mode"
        private const val KEY_FCM_TOKEN = "fcm_token"
        private const val KEY_LANG = "app_lang"
        private const val KEY_SERVER_URL = "server_base_url"
        private const val KEY_APP_NAME = "app_brand_name"
        private const val KEY_APP_TAGLINE = "app_brand_tagline"
        private const val KEY_APP_LOCK_PIN_HASH = "app_lock_pin_hash"
        private const val KEY_APP_LOCK_BIO = "app_lock_bio_enabled"
        private const val KEY_EQUIPPED_FRAME = "equipped_frame"
        private const val KEY_EQUIPPED_BADGE = "equipped_badge"

        fun normalizeServerUrl(raw: String): String {
            var u = raw.trim()
            if (u.isEmpty()) u = BuildConfig.DEFAULT_BASE_URL
            if (!u.startsWith("http://", ignoreCase = true) &&
                !u.startsWith("https://", ignoreCase = true)
            ) {
                u = "https://$u"
            }
            if (!u.endsWith("/")) {
                u = "$u/"
            }
            return u
        }
    }
}
