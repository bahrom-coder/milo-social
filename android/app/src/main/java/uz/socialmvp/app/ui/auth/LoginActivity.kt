package uz.socialmvp.app.ui.auth

import android.content.Intent
import android.content.res.ColorStateList
import android.graphics.Color
import android.os.Bundle
import android.text.InputType
import android.view.View
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.app.AppCompatDelegate
import androidx.lifecycle.lifecycleScope
import kotlinx.coroutines.launch
import uz.socialmvp.app.BuildConfig
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.ForgotPasswordRequest
import uz.socialmvp.app.data.model.LoginRequest
import uz.socialmvp.app.data.model.LoginSmsRequest
import uz.socialmvp.app.data.model.RegisterPhoneRequest
import uz.socialmvp.app.data.model.RegisterRequest
import uz.socialmvp.app.data.model.ResetPasswordRequest
import uz.socialmvp.app.data.model.SendSmsCodeRequest
import uz.socialmvp.app.data.model.Verify2faRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityLoginBinding
import uz.socialmvp.app.ui.feed.FeedActivity

class LoginActivity : AppCompatActivity() {

    private lateinit var binding: ActivityLoginBinding
    private lateinit var tokenManager: TokenManager
    private var isRegisterMode = false
    private var isPhoneChannel = false
    private var smsRequiredOnRegister = false
    private var hasSmsGateway = false
    private var virtualSmsAvailable = false
    private var registrationEnabled = true

    override fun onCreate(savedInstanceState: Bundle?) {
        tokenManager = TokenManager(this)
        AppCompatDelegate.setDefaultNightMode(
            if (tokenManager.isDarkMode()) AppCompatDelegate.MODE_NIGHT_YES
            else AppCompatDelegate.MODE_NIGHT_NO
        )

        super.onCreate(savedInstanceState)

        if (tokenManager.isLoggedIn()) {
            openFeed()
            return
        }

        binding = ActivityLoginBinding.inflate(layoutInflater)
        setContentView(binding.root)

        applyBrandAndServerUi()
        setupPasswordToggle()
        setupModeSwitch()
        setupSubmit()
        binding.btnForgotPassword.setOnClickListener { showForgotPasswordDialog() }
        if (BuildConfig.DEBUG) {
            binding.tvBrandTitle.setOnLongClickListener {
                showServerConfigDialog()
                true
            }
        }

        fetchServerConfig()
    }

    private fun setupPasswordToggle() {
        var visible = false
        binding.btnTogglePassword.setOnClickListener {
            visible = !visible
            val curPos = binding.etPassword.selectionEnd.coerceAtLeast(0)
            binding.etPassword.inputType = if (visible) {
                InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD
            } else {
                InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
            }
            binding.etPassword.setSelection(curPos.coerceAtMost(binding.etPassword.text?.length ?: 0))
            binding.btnTogglePassword.alpha = if (visible) 1f else 0.55f
        }
    }

    private fun applyBrandAndServerUi() {
        binding.tvBrandTitle.text = tokenManager.getAppName()
        val tagline = tokenManager.getAppTagline()
        binding.tvBrandSubtitle.text = tagline.ifBlank { "Ijtimoiy tarmoq" }
    }

    private fun fetchServerConfig() {
        lifecycleScope.launch {
            runCatching { RetrofitClient.getApiService(tokenManager).getAuthConfig() }
                .onSuccess { cfg ->
                    smsRequiredOnRegister = cfg.smsRequiredOnRegister
                    hasSmsGateway = cfg.hasSmsGateway
                    virtualSmsAvailable = cfg.virtualSmsAvailable
                    registrationEnabled = cfg.registrationEnabled
                    if (cfg.appName.isNotBlank()) tokenManager.setAppName(cfg.appName)
                    tokenManager.setAppTagline(cfg.appTagline)
                    applyBrandAndServerUi()
                    updateModeUi()
                }
        }
    }

    private fun setupModeSwitch() {
        binding.btnTabLogin.setOnClickListener {
            isRegisterMode = false
            isPhoneChannel = false
            updateModeUi()
        }
        binding.btnTabRegister.setOnClickListener {
            isRegisterMode = true
            isPhoneChannel = true
            updateModeUi()
        }
        binding.btnAuthMethodSwitch.setOnClickListener {
            isPhoneChannel = !isPhoneChannel
            updateModeUi()
        }
        binding.btnSendSmsCode.setOnClickListener {
            val phone = binding.etPhone.text?.toString()?.trim().orEmpty()
            if (phone.isEmpty()) {
                Toast.makeText(this, "Telefon raqamini kiriting", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            val purpose = if (isRegisterMode) "register" else "login"
            val api = RetrofitClient.getApiService(tokenManager)
            binding.btnSendSmsCode.isEnabled = false
            lifecycleScope.launch {
                try {
                    val res = api.sendSmsCode(request = SendSmsCodeRequest(phone, purpose))
                    val hint = res.devCode?.let { " (Test SMS: $it)" } ?: ""
                    Toast.makeText(this@LoginActivity, (res.message ?: "SMS yuborildi") + hint, Toast.LENGTH_LONG).show()
                } catch (e: Exception) {
                    Toast.makeText(this@LoginActivity, parseError(e), Toast.LENGTH_SHORT).show()
                } finally {
                    binding.btnSendSmsCode.isEnabled = true
                }
            }
        }
        updateModeUi()
    }

    private fun updateModeUi() {
        binding.btnTabLogin.backgroundTintList = ColorStateList.valueOf(
            if (!isRegisterMode) androidx.core.content.ContextCompat.getColor(this, uz.socialmvp.app.R.color.brand_primary)
            else Color.TRANSPARENT
        )
        binding.btnTabLogin.setTextColor(
            if (!isRegisterMode) Color.WHITE
            else androidx.core.content.ContextCompat.getColor(this, uz.socialmvp.app.R.color.text_primary)
        )
        binding.btnTabRegister.visibility = if (registrationEnabled) View.VISIBLE else View.GONE
        binding.btnTabRegister.backgroundTintList = ColorStateList.valueOf(
            if (isRegisterMode) androidx.core.content.ContextCompat.getColor(this, uz.socialmvp.app.R.color.brand_primary)
            else Color.TRANSPARENT
        )
        binding.btnTabRegister.setTextColor(
            if (isRegisterMode) Color.WHITE
            else androidx.core.content.ContextCompat.getColor(this, uz.socialmvp.app.R.color.text_primary)
        )

        if (isRegisterMode) {
            binding.btnAuthMethodSwitch.visibility = View.VISIBLE
            binding.etUsername.visibility = View.VISIBLE
            binding.btnForgotPassword.visibility = View.GONE
            binding.passwordRowLayout.visibility = View.VISIBLE
            binding.etReferralCode.visibility = View.VISIBLE
            if (isPhoneChannel) {
                binding.btnAuthMethodSwitch.text = "✉ Email orqali ro'yxatdan o'tish"
                binding.phoneRowLayout.visibility = View.VISIBLE
                val showSmsControls = smsRequiredOnRegister
                binding.btnSendSmsCode.visibility = if (showSmsControls) View.VISIBLE else View.GONE
                binding.etSmsCode.visibility = if (showSmsControls) View.VISIBLE else View.GONE
                if (!showSmsControls) binding.etSmsCode.text?.clear()
                binding.etSmsCode.hint = "SMS dan kelgan 6 xonali kod"
                binding.etLoginOrEmail.visibility = View.GONE
            } else {
                binding.btnAuthMethodSwitch.text = "📱 Telefon orqali ro'yxatdan o'tish"
                binding.phoneRowLayout.visibility = View.GONE
                binding.etSmsCode.visibility = View.GONE
                binding.etLoginOrEmail.visibility = View.VISIBLE
                binding.etLoginOrEmail.hint = "Email"
            }
            binding.btnSubmitAuth.text = "Ro'yxatdan o'tish"
        } else {
            if (!smsRequiredOnRegister && isPhoneChannel) {
                isPhoneChannel = false
            }
            binding.btnAuthMethodSwitch.visibility = if (smsRequiredOnRegister) View.VISIBLE else View.GONE
            binding.etUsername.visibility = View.GONE
            binding.etReferralCode.visibility = View.GONE
            binding.btnForgotPassword.visibility = View.VISIBLE
            if (isPhoneChannel) {
                binding.btnAuthMethodSwitch.text = "🔐 Parol bilan kirish (username/email/tel)"
                binding.phoneRowLayout.visibility = View.VISIBLE
                binding.btnSendSmsCode.visibility = View.VISIBLE
                binding.etSmsCode.visibility = View.VISIBLE
                binding.etSmsCode.hint = "SMS dan kelgan 6 xonali kod"
                binding.etLoginOrEmail.visibility = View.GONE
                binding.passwordRowLayout.visibility = View.GONE
            } else {
                binding.btnAuthMethodSwitch.text = "📱 SMS kod bilan kirish"
                binding.phoneRowLayout.visibility = View.GONE
                binding.etSmsCode.visibility = View.GONE
                binding.etSmsCode.text?.clear()
                binding.etLoginOrEmail.visibility = View.VISIBLE
                binding.etLoginOrEmail.hint = "Username, Email yoki Telefon"
                binding.passwordRowLayout.visibility = View.VISIBLE
            }
            binding.btnSubmitAuth.text = "Kirish"
        }
    }

    private fun setupSubmit() {
        binding.btnSubmitAuth.setOnClickListener {
            val loginOrEmail = binding.etLoginOrEmail.text?.toString()?.trim().orEmpty()
            val password = binding.etPassword.text?.toString().orEmpty()
            val username = binding.etUsername.text?.toString()?.trim().orEmpty()
            val phone = binding.etPhone.text?.toString()?.trim().orEmpty()
            val smsCode = binding.etSmsCode.text?.toString()?.trim().orEmpty()

            if (isRegisterMode) {
                if (!registrationEnabled) {
                    Toast.makeText(this, "Hozircha yangi ro'yxatdan o'tish vaqtincha yopilgan", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                if (username.isEmpty() || password.length < 6) {
                    Toast.makeText(this, "Username va kamida 6 belgili parol kiriting", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                if (isPhoneChannel && phone.isEmpty()) {
                    Toast.makeText(this, "Telefon raqamini kiriting", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                if (isPhoneChannel && (smsRequiredOnRegister || smsCode.isNotEmpty()) && smsCode.length != 6) {
                    Toast.makeText(this, "6 xonali SMS kodini kiriting", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                if (!isPhoneChannel && loginOrEmail.isEmpty()) {
                    Toast.makeText(this, "Email manzilini kiriting", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
            } else {
                if (isPhoneChannel && (phone.isEmpty() || smsCode.length != 6)) {
                    Toast.makeText(this, "Telefon va 6 xonali SMS kodini kiriting", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                if (!isPhoneChannel && (loginOrEmail.isEmpty() || password.isEmpty())) {
                    Toast.makeText(this, "Login va parolni kiriting", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
            }

            binding.btnSubmitAuth.isEnabled = false
            val api = RetrofitClient.getApiService(tokenManager)

            val refCode = binding.etReferralCode.text?.toString()?.trim()?.removePrefix("@")?.takeIf { it.isNotEmpty() }
            lifecycleScope.launch {
                try {
                    val res = when {
                        isRegisterMode && isPhoneChannel ->
                            api.registerPhone(request = RegisterPhoneRequest(username, phone, smsCode, password, refCode))
                        isRegisterMode ->
                            api.register(request = RegisterRequest(username, loginOrEmail, password, refCode))
                        isPhoneChannel ->
                            api.loginSms(request = LoginSmsRequest(phone, smsCode))
                        else ->
                            api.login(request = LoginRequest(loginOrEmail, password))
                    }

                    val token = res.token
                    val user = res.user
                    if (res.requires2fa && !res.tempToken.isNullOrBlank()) {
                        showTwoFactorDialog(res.tempToken, res.devCode)
                    } else if (res.success && token != null && user != null) {
                        tokenManager.saveSession(token, user.id, user.username, user.email.orEmpty(), user.avatarPath, user.role)
                        openFeed()
                    } else {
                        Toast.makeText(this@LoginActivity, res.error ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                } catch (e: Exception) {
                    Toast.makeText(this@LoginActivity, parseError(e), Toast.LENGTH_SHORT).show()
                } finally {
                    binding.btnSubmitAuth.isEnabled = true
                }
            }
        }
    }

    private fun showServerConfigDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val etUrl = EditText(this).apply {
            hint = "https://fastpayy.uz/"
            setText(tokenManager.getServerUrl())
            inputType = android.text.InputType.TYPE_TEXT_VARIATION_URI
        }
        box.addView(etUrl)

        AlertDialog.Builder(this)
            .setTitle("🌐 Server manzili")
            .setMessage("API manzilini kiriting (masalan: ${BuildConfig.DEFAULT_BASE_URL} yoki emulyator uchun http://10.0.2.2:8088/)")
            .setView(box)
            .setPositiveButton("Saqlash") { _, _ ->
                val raw = etUrl.text.toString().trim()
                val updated = RetrofitClient.setBaseUrl(tokenManager, raw)
                applyBrandAndServerUi()
                fetchServerConfig()
                Toast.makeText(this, "Server ulandi: $updated", Toast.LENGTH_SHORT).show()
            }
            .setNeutralButton("fastpayy.uz") { _, _ ->
                val updated = RetrofitClient.setBaseUrl(tokenManager, BuildConfig.DEFAULT_BASE_URL)
                applyBrandAndServerUi()
                fetchServerConfig()
                Toast.makeText(this, "Server tiklandi: $updated", Toast.LENGTH_SHORT).show()
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showTwoFactorDialog(tempToken: String, devCode: String?) {
        val hintText = if (!devCode.isNullOrBlank()) "6 xonali kod (Test: $devCode)" else "6 xonali 2FA kod"
        val etCode = EditText(this).apply { hint = hintText }
        AlertDialog.Builder(this)
            .setTitle("2FA Tasdiqlash")
            .setView(etCode)
            .setPositiveButton("Tasdiqlash") { _, _ ->
                val code = etCode.text.toString().trim()
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    try {
                        val res = api.verify2fa(request = Verify2faRequest(tempToken, code))
                        val tk = res.token
                        val u = res.user
                        if (res.success && tk != null && u != null) {
                            tokenManager.saveSession(tk, u.id, u.username, u.email.orEmpty(), u.avatarPath, u.role)
                            openFeed()
                        } else {
                            Toast.makeText(this@LoginActivity, res.error ?: "2FA xatosi", Toast.LENGTH_SHORT).show()
                        }
                    } catch (e: Exception) {
                        Toast.makeText(this@LoginActivity, parseError(e), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showForgotPasswordDialog() {
        val etTarget = EditText(this).apply { hint = "Email yoki Telefon (+998...)" }
        AlertDialog.Builder(this)
            .setTitle("Parolni tiklash")
            .setView(etTarget)
            .setPositiveButton("Kod yuborish") { _, _ ->
                val target = etTarget.text.toString().trim()
                if (target.isNotEmpty()) {
                    requestResetCode(target)
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun requestResetCode(target: String) {
        val isPhone = !target.contains("@")
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.forgotPassword(
                    request = if (isPhone) ForgotPasswordRequest(phone = target) else ForgotPasswordRequest(email = target)
                )
                val msg = (res.message ?: "Kod yuborildi") + (res.devCode?.let { " (Kod: $it)" } ?: "")
                Toast.makeText(this@LoginActivity, msg, Toast.LENGTH_LONG).show()
                showConfirmResetDialog(target, isPhone)
            } catch (e: Exception) {
                Toast.makeText(this@LoginActivity, parseError(e), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showConfirmResetDialog(target: String, isPhone: Boolean) {
        val layout = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val etCode = EditText(this).apply { hint = "6 xonali kod" }
        val etNewPass = EditText(this).apply {
            hint = "Yangi parol (kamida 6 belgi)"
            inputType = android.text.InputType.TYPE_CLASS_TEXT or
                android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD
        }
        layout.addView(etCode)
        layout.addView(etNewPass)

        AlertDialog.Builder(this)
            .setTitle("Yangi parol o'rnatish")
            .setView(layout)
            .setPositiveButton("Yangilash") { _, _ ->
                val code = etCode.text.toString().trim()
                val newPass = etNewPass.text.toString()
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    try {
                        val req = if (isPhone) {
                            ResetPasswordRequest(phone = target, code = code, newPassword = newPass)
                        } else {
                            ResetPasswordRequest(email = target, code = code, newPassword = newPass)
                        }
                        val res = api.resetPassword(request = req)
                        Toast.makeText(this@LoginActivity, res.message ?: "Yangilandi", Toast.LENGTH_SHORT).show()
                    } catch (e: Exception) {
                        Toast.makeText(this@LoginActivity, parseError(e), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun parseError(e: Exception): String = RetrofitClient.parseError(e)

    private fun openFeed() {
        startActivity(Intent(this, FeedActivity::class.java))
        finish()
    }
}
