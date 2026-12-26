package uz.socialmvp.app.ui.auth

import android.content.Intent
import android.os.Bundle
import android.view.HapticFeedbackConstants
import android.view.View
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import uz.socialmvp.app.MiloApplication
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.OfflineStore
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.databinding.ActivityLockScreenBinding

class LockScreenActivity : AppCompatActivity() {

    private lateinit var binding: ActivityLockScreenBinding
    private lateinit var tokenManager: TokenManager

    private var mode: String = MODE_UNLOCK
    private var firstSetupPin: String? = null
    private val digits = StringBuilder()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityLockScreenBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        mode = intent.getStringExtra(EXTRA_MODE) ?: MODE_UNLOCK

        if (mode == MODE_UNLOCK && !tokenManager.isAppLockEnabled()) {
            (application as? MiloApplication)?.markUnlocked()
            finish()
            return
        }

        setupUiForMode()
        setupKeypad()

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (mode == MODE_SETUP) {
                    setResult(RESULT_CANCELED)
                    finish()
                } else {
                    moveTaskToBack(true)
                }
            }
        })

        if (mode == MODE_UNLOCK && tokenManager.isBiometricEnabled() && canUseBiometric()) {
            binding.root.post { launchBiometricPrompt() }
        }
    }

    private fun setupUiForMode() {
        val bioAvailable = canUseBiometric()
        if (mode == MODE_SETUP) {
            binding.tvLockTitle.text = "Yangi PIN o'rnating"
            binding.tvLockSubtitle.text = "4 ta raqamdan iborat maxfiy PIN kod kiriting"
            binding.keyBio.visibility = View.INVISIBLE
            binding.btnLockSecondaryAction.text = "Bekor qilish"
            binding.btnLockSecondaryAction.setOnClickListener {
                setResult(RESULT_CANCELED)
                finish()
            }
        } else {
            binding.tvLockTitle.text = "Milo himoyalangan"
            binding.tvLockSubtitle.text = "Davom etish uchun 4 raqamli PIN kiriting"
            binding.keyBio.visibility =
                if (tokenManager.isBiometricEnabled() && bioAvailable) View.VISIBLE else View.INVISIBLE
            binding.keyBio.setOnClickListener { launchBiometricPrompt() }
            binding.btnLockSecondaryAction.text = "PIN unutdingizmi? Akkauntdan chiqish"
            binding.btnLockSecondaryAction.setOnClickListener { confirmForgotPinLogout() }
        }
        renderDots()
    }

    private fun setupKeypad() {
        val keys = listOf(
            binding.key0 to "0",
            binding.key1 to "1",
            binding.key2 to "2",
            binding.key3 to "3",
            binding.key4 to "4",
            binding.key5 to "5",
            binding.key6 to "6",
            binding.key7 to "7",
            binding.key8 to "8",
            binding.key9 to "9"
        )
        keys.forEach { (view, digit) ->
            view.setOnClickListener {
                it.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY)
                onDigitPressed(digit)
            }
        }
        binding.keyBackspace.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY)
            if (digits.isNotEmpty()) {
                digits.deleteCharAt(digits.length - 1)
                binding.tvLockError.text = ""
                renderDots()
            }
        }
    }

    private fun onDigitPressed(d: String) {
        if (digits.length >= 4) return
        digits.append(d)
        binding.tvLockError.text = ""
        renderDots()
        if (digits.length == 4) {
            binding.root.postDelayed({ evaluatePin(digits.toString()) }, 90L)
        }
    }

    private fun renderDots() {
        val dots = listOf(binding.dot1, binding.dot2, binding.dot3, binding.dot4)
        dots.forEachIndexed { idx, v ->
            v.setBackgroundResource(
                if (idx < digits.length) R.drawable.bg_circle_blue else R.drawable.bg_circle_soft
            )
        }
    }

    private fun evaluatePin(pin: String) {
        if (mode == MODE_SETUP) {
            val first = firstSetupPin
            if (first == null) {
                firstSetupPin = pin
                digits.clear()
                renderDots()
                binding.tvLockTitle.text = "PIN kodni tasdiqlang"
                binding.tvLockSubtitle.text = "Xuddi shu 4 ta raqamni qayta kiriting"
                return
            }
            if (first != pin) {
                firstSetupPin = null
                digits.clear()
                renderDots()
                binding.tvLockTitle.text = "Yangi PIN o'rnating"
                binding.tvLockSubtitle.text = "4 ta raqamdan iborat maxfiy PIN kod kiriting"
                binding.tvLockError.text = "PIN kodlar mos kelmadi, qayta urining"
                shakeDots()
                return
            }

            tokenManager.setAppLockPin(pin)
            if (canUseBiometric()) {
                AlertDialog.Builder(this)
                    .setTitle("Barmoq izi orqali ochish")
                    .setMessage("Keyingi safar barmoq izi / Face ID bilan ham qulfdan ochishni yoqasizmi?")
                    .setPositiveButton("Yoqish") { _, _ ->
                        tokenManager.setBiometricEnabled(true)
                        finishSetupSuccess()
                    }
                    .setNegativeButton("Keyinroq") { _, _ ->
                        tokenManager.setBiometricEnabled(false)
                        finishSetupSuccess()
                    }
                    .setCancelable(false)
                    .show()
            } else {
                tokenManager.setBiometricEnabled(false)
                finishSetupSuccess()
            }
            return
        }

        if (tokenManager.verifyAppLockPin(pin)) {
            (application as? MiloApplication)?.markUnlocked()
            finish()
        } else {
            digits.clear()
            renderDots()
            binding.tvLockError.text = "Noto'g'ri PIN kod!"
            shakeDots()
        }
    }

    private fun finishSetupSuccess() {
        (application as? MiloApplication)?.markUnlocked()
        Toast.makeText(this, "Ilova qulfi faollashtirildi", Toast.LENGTH_SHORT).show()
        setResult(RESULT_OK)
        finish()
    }

    private fun shakeDots() {
        binding.pinDotsRow.animate().translationX(14f).setDuration(50).withEndAction {
            binding.pinDotsRow.animate().translationX(-14f).setDuration(60).withEndAction {
                binding.pinDotsRow.animate().translationX(0f).setDuration(50).start()
            }.start()
        }.start()
    }

    private fun canUseBiometric(): Boolean {
        val bm = BiometricManager.from(this)
        val res = bm.canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_WEAK)
        return res == BiometricManager.BIOMETRIC_SUCCESS
    }

    private fun launchBiometricPrompt() {
        if (!canUseBiometric()) return
        val executor = ContextCompat.getMainExecutor(this)
        val prompt = BiometricPrompt(
            this,
            executor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    (application as? MiloApplication)?.markUnlocked()
                    finish()
                }
            }
        )
        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle("Milo qulfini ochish")
            .setSubtitle("Barmoq izi yoki yuzingizni tasdiqlang")
            .setNegativeButtonText("PIN kiritish")
            .build()
        runCatching { prompt.authenticate(info) }
    }

    private fun confirmForgotPinLogout() {
        AlertDialog.Builder(this)
            .setTitle("Akkauntdan chiqish")
            .setMessage("PIN kodni tiklash uchun akkauntdan chiqib qayta login qilasiz. Barcha mahalliy kesh tozalanadi.")
            .setPositiveButton("Chiqish") { _, _ ->
                runCatching { OfflineStore(this).clearAll() }
                tokenManager.clearSession()
                (application as? MiloApplication)?.markUnlocked()
                val intent = Intent(this, LoginActivity::class.java).apply {
                    flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                }
                startActivity(intent)
                finish()
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    companion object {
        const val EXTRA_MODE = "lock_mode"
        const val MODE_UNLOCK = "unlock"
        const val MODE_SETUP = "setup"
    }
}
