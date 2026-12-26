package uz.socialmvp.app

import android.app.Activity
import android.app.Application
import android.content.Intent
import android.os.Build
import android.os.Bundle
import android.os.SystemClock
import coil.ImageLoader
import coil.ImageLoaderFactory
import coil.decode.GifDecoder
import coil.decode.ImageDecoderDecoder
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.ui.auth.LockScreenActivity
import uz.socialmvp.app.ui.auth.LoginActivity

class MiloApplication : Application(), ImageLoaderFactory, Application.ActivityLifecycleCallbacks {

    @Volatile
    private var startedActivities = 0

    @Volatile
    private var lastBackgroundAtMs = 0L

    @Volatile
    private var needsUnlock = false

    @Volatile
    private var suppressNextLock = false

    override fun onCreate() {
        super.onCreate()
        val tm = TokenManager(this)
        needsUnlock = tm.isLoggedIn() && tm.isAppLockEnabled()
        registerActivityLifecycleCallbacks(this)
    }

    override fun newImageLoader(): ImageLoader {
        return ImageLoader.Builder(this)
            .components {
                if (Build.VERSION.SDK_INT >= 28) {
                    add(ImageDecoderDecoder.Factory())
                } else {
                    add(GifDecoder.Factory())
                }
            }
            .crossfade(true)
            .build()
    }

    fun markUnlocked() {
        needsUnlock = false
        lastBackgroundAtMs = 0L
        suppressNextLock = false
    }

    fun requireLockOnNextResume() {
        val tm = TokenManager(this)
        if (tm.isLoggedIn() && tm.isAppLockEnabled()) {
            needsUnlock = true
        }
    }

    /** External file pickers can momentarily background the app; skip re-lock once if short. */
    fun suppressNextLockOnce() {
        suppressNextLock = true
    }

    override fun onActivityCreated(activity: Activity, savedInstanceState: Bundle?) {}

    override fun onActivityStarted(activity: Activity) {
        val comingFromBackground = (startedActivities == 0)
        startedActivities++
        if (activity is LockScreenActivity) return

        val tm = TokenManager(this)
        if (!tm.isLoggedIn() || !tm.isAppLockEnabled()) {
            needsUnlock = false
            return
        }

        if (comingFromBackground && lastBackgroundAtMs > 0L) {
            val elapsed = SystemClock.elapsedRealtime() - lastBackgroundAtMs
            if (suppressNextLock && elapsed < EXTENDED_PICKER_GRACE_MS) {
                suppressNextLock = false
            } else if (elapsed >= LOCK_TIMEOUT_MS) {
                needsUnlock = true
            }
        }
        suppressNextLock = false

        if (needsUnlock && activity !is LoginActivity) {
            val intent = Intent(activity, LockScreenActivity::class.java).apply {
                addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP)
            }
            activity.startActivity(intent)
        }
    }

    override fun onActivityResumed(activity: Activity) {}
    override fun onActivityPaused(activity: Activity) {}

    override fun onActivityStopped(activity: Activity) {
        startedActivities = maxOf(0, startedActivities - 1)
        if (startedActivities == 0) {
            lastBackgroundAtMs = SystemClock.elapsedRealtime()
        }
    }

    override fun onActivitySaveInstanceState(activity: Activity, outState: Bundle) {}
    override fun onActivityDestroyed(activity: Activity) {}

    companion object {
        private const val LOCK_TIMEOUT_MS = 15_000L
        private const val EXTENDED_PICKER_GRACE_MS = 120_000L
    }
}
