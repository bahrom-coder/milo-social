package uz.socialmvp.app.ui.admin

import android.content.res.ColorStateList
import android.os.Bundle
import androidx.core.content.ContextCompat
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.CheckBox
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import kotlinx.coroutines.launch
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.AdminAdjustWalletRequest
import uz.socialmvp.app.data.model.AdminBanRequest
import uz.socialmvp.app.data.model.AdminBroadcastRequest
import uz.socialmvp.app.data.model.AdminClubDto
import uz.socialmvp.app.data.model.AdminClubIdRequest
import uz.socialmvp.app.data.model.AdminCommentDto
import uz.socialmvp.app.data.model.AdminCommentIdRequest
import uz.socialmvp.app.data.model.AdminCreatePromoRequest
import uz.socialmvp.app.data.model.AdminCreateUserRequest
import uz.socialmvp.app.data.model.AdminCreateOfficialGroupRequest
import uz.socialmvp.app.data.model.AdminGroupDto
import uz.socialmvp.app.data.model.AdminGroupIdRequest
import uz.socialmvp.app.data.model.AdminUpdateGroupSettingsRequest
import uz.socialmvp.app.data.model.GroupDeleteMessageRequest
import uz.socialmvp.app.data.model.AdminPaymentTxDto
import uz.socialmvp.app.data.model.AdminPostDto
import uz.socialmvp.app.data.model.AdminPostStatusRequest
import uz.socialmvp.app.data.model.AdminPromoDto
import uz.socialmvp.app.data.model.AdminPromoIdRequest
import uz.socialmvp.app.data.model.AdminReportDto
import uz.socialmvp.app.data.model.AdminResetPasswordRequest
import uz.socialmvp.app.data.model.AdminReviewVerificationRequest
import uz.socialmvp.app.data.model.AdminSaveSettingsRequest
import uz.socialmvp.app.data.model.AdminSettingsMapDto
import uz.socialmvp.app.data.model.AdminSpaceDto
import uz.socialmvp.app.data.model.AdminSpaceIdRequest
import uz.socialmvp.app.data.model.AdminStreamDto
import uz.socialmvp.app.data.model.AdminStreamIdRequest
import uz.socialmvp.app.data.model.AdminTxIdRequest
import uz.socialmvp.app.data.model.AdminUserDto
import uz.socialmvp.app.data.model.AdminUserIdRequest
import uz.socialmvp.app.data.model.AdminWarnUserRequest
import uz.socialmvp.app.data.model.PostIdRequest
import uz.socialmvp.app.data.model.ResolveReportRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityAdminBinding
import uz.socialmvp.app.databinding.ItemAdminRowBinding

class AdminActivity : AppCompatActivity() {

    private lateinit var binding: ActivityAdminBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: AdminRowAdapter

    private var activeTab = "reports"
    private var currentSettings = AdminSettingsMapDto()

    data class AdminDisplayItem(
        val title: String,
        val subtitle: String,
        val onClick: () -> Unit
    )

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        tokenManager = TokenManager(this)
        if (!tokenManager.isLoggedIn() || tokenManager.getRole() != "admin") {
            Toast.makeText(this, "Faqat administratorlar uchun", Toast.LENGTH_SHORT).show()
            finish()
            return
        }

        binding = ActivityAdminBinding.inflate(layoutInflater)
        setContentView(binding.root)

        adapter = AdminRowAdapter()
        binding.recyclerAdminItems.layoutManager = LinearLayoutManager(this)
        binding.recyclerAdminItems.adapter = adapter

        binding.btnBackAdmin.setOnClickListener { finish() }
        binding.btnRefreshAdmin.setOnClickListener { reloadActiveTab() }
        binding.btnTabReports.setOnClickListener { switchTab("reports") }
        binding.btnTabUsers.setOnClickListener { switchTab("users") }
        binding.btnTabPosts.setOnClickListener { switchTab("posts") }
        binding.btnTabComments.setOnClickListener { switchTab("comments") }
        binding.btnTabLiveClubs.setOnClickListener { switchTab("live_clubs") }
        binding.btnTabFinanceSystem.setOnClickListener { switchTab("finance_system") }
        binding.btnTabPromos.setOnClickListener { switchTab("promos") }
        binding.btnTabAudit.setOnClickListener { switchTab("audit") }
        binding.btnAdminSearchGo.setOnClickListener { reloadActiveTab() }
        binding.btnCreateUser.setOnClickListener { showCreateUserDialog() }
        binding.btnCreateOfficialGroup.setOnClickListener { showCreateOfficialGroupDialog() }
        binding.btnCreatePromo.setOnClickListener { showCreatePromoDialog() }
        binding.btnEditSiteSettings.setOnClickListener { showSiteSettingsDialog() }
        binding.btnBroadcastNotice.setOnClickListener { showBroadcastDialog() }
        binding.btnCleanupSystem.setOnClickListener {
            execAdminCall { RetrofitClient.getApiService(tokenManager).adminCleanupSystem() }
        }

        switchTab("reports")
    }

    private fun switchTab(tab: String) {
        activeTab = tab
        val brand = ContextCompat.getColor(this, R.color.brand_primary)
        val onBrand = ContextCompat.getColor(this, R.color.brand_on_primary)
        val cardBg = ContextCompat.getColor(this, R.color.card_bg)
        val textPrim = ContextCompat.getColor(this, R.color.text_primary)
        val tabs = listOf(
            binding.btnTabReports to "reports",
            binding.btnTabUsers to "users",
            binding.btnTabPosts to "posts",
            binding.btnTabComments to "comments",
            binding.btnTabLiveClubs to "live_clubs",
            binding.btnTabFinanceSystem to "finance_system",
            binding.btnTabPromos to "promos",
            binding.btnTabAudit to "audit"
        )
        tabs.forEach { (btn, key) ->
            val active = key == tab
            btn.backgroundTintList = ColorStateList.valueOf(if (active) brand else cardBg)
            btn.setTextColor(if (active) onBrand else textPrim)
        }
        binding.adminSearchRow.visibility =
            if (tab == "users" || tab == "posts" || tab == "comments" || tab == "live_clubs" || tab == "promos") View.VISIBLE else View.GONE
        binding.btnCreateUser.visibility = if (tab == "users") View.VISIBLE else View.GONE
        binding.btnCreateOfficialGroup.visibility = if (tab == "live_clubs") View.VISIBLE else View.GONE
        binding.btnCreatePromo.visibility = if (tab == "promos") View.VISIBLE else View.GONE
        binding.adminSystemActionsRow.visibility =
            if (tab == "finance_system" || tab == "audit") View.VISIBLE else View.GONE
        reloadActiveTab()
    }

    private fun reloadActiveTab() {
        val api = RetrofitClient.getApiService(tokenManager)
        val q = binding.etAdminSearch.text?.toString()?.trim().orEmpty()
        lifecycleScope.launch {
            runCatching {
                val dash = api.getAdminDashboard()
                val st = dash.stats
                currentSettings = dash.settings
                binding.tvAdminStatsSummary.text =
                    "👤 ${st.usersCount} (24s: ${st.active24hCount}, Ban: ${st.bannedUsersCount})  •  🚩 Ochiq: ${st.openReportsCount}\n" +
                        "📝 ${st.postsCount} post  •  📺 ${st.activeStreamsCount} efir (PvP: ${st.pvpStreamsCount})  •  💳 ${st.paidRevenueUzs} so'm"

                when (activeTab) {
                    "reports" -> {
                        val rows = dash.reports.map { r ->
                            AdminDisplayItem(
                                title = "#${r.id} [${r.status}] ${r.targetType.uppercase()} #${r.targetId} — @${r.reporterUsername}",
                                subtitle = "Sabab: ${r.reason}\nMatn: ${r.targetPreview}",
                                onClick = { showReportActionsDialog(r) }
                            )
                        }
                        adapter.submit(rows)
                    }
                    "users" -> {
                        val res = api.getAdminUsers(q = q)
                        val rows = mutableListOf<AdminDisplayItem>()
                        runCatching { api.getAdminVerificationRequests(status = "pending") }.getOrNull()?.requests?.forEach { vr ->
                            rows.add(
                                AdminDisplayItem(
                                    title = "✓ Verifikatsiya arizasi: @${vr.username} (${vr.fullName})",
                                    subtitle = "[${vr.category}] ${vr.reason} • Obunachilar: ${vr.followersCount}",
                                    onClick = {
                                        AlertDialog.Builder(this@AdminActivity)
                                            .setTitle("✓ @${vr.username} Verifikatsiya")
                                            .setMessage("${vr.fullName} [${vr.category}]\n\n${vr.reason}\n${vr.socialLink ?: ""}")
                                            .setPositiveButton("✓ Tasdiqlash") { _, _ ->
                                                lifecycleScope.launch {
                                                    runCatching {
                                                        api.reviewAdminVerification(request = AdminReviewVerificationRequest(vr.id, "approve"))
                                                    }.onSuccess { r ->
                                                        Toast.makeText(this@AdminActivity, r.message ?: "Tasdiqlandi", Toast.LENGTH_SHORT).show()
                                                        reloadActiveTab()
                                                    }
                                                }
                                            }
                                            .setNegativeButton("Rad etish") { _, _ ->
                                                lifecycleScope.launch {
                                                    runCatching {
                                                        api.reviewAdminVerification(request = AdminReviewVerificationRequest(vr.id, "reject"))
                                                    }.onSuccess { r ->
                                                        Toast.makeText(this@AdminActivity, r.message ?: "Rad etildi", Toast.LENGTH_SHORT).show()
                                                        reloadActiveTab()
                                                    }
                                                }
                                            }
                                            .setNeutralButton("Bekor", null)
                                            .show()
                                    }
                                )
                            )
                        }
                        res.users.forEach { u ->
                            val vTag = if (u.emailVerified || u.phoneVerified) " ✓" else ""
                            val rTag = if (u.role == "admin") "🛡 Yagona Admin" else "user"
                            val bTag = if (u.isBanned) " [BAN]" else ""
                            val contact = listOfNotNull(u.email, u.phone).filter { it.isNotBlank() }.joinToString(" • ").ifBlank { "-" }
                            rows.add(
                                AdminDisplayItem(
                                    title = "@${u.username}$vTag ($rTag)$bTag",
                                    subtitle = "$contact • 💳 ${u.walletBalanceUzs} so'm • 🪙 ${u.coinsBalance} • ⭐ ${u.karmaPoints}",
                                    onClick = { showUserActionsDialog(u) }
                                )
                            )
                        }
                        adapter.submit(rows)
                    }
                    "posts" -> {
                        val res = api.getAdminPosts(q = q)
                        val rows = res.posts.map { p ->
                            AdminDisplayItem(
                                title = "#${p.id} @${p.username} [${p.status}]",
                                subtitle = "${p.content.take(120)}\n❤ ${p.likesCount} • 💬 ${p.commentsCount} • 💳 ${p.donationsTotalUzs} so'm",
                                onClick = { showPostActionsDialog(p) }
                            )
                        }
                        adapter.submit(rows)
                    }
                    "comments" -> {
                        val res = api.getAdminComments(q = q)
                        val rows = res.comments.map { c ->
                            AdminDisplayItem(
                                title = "Izoh #${c.id} @${c.username} → Post #${c.postId}",
                                subtitle = c.content.take(140),
                                onClick = { showCommentActionsDialog(c) }
                            )
                        }
                        adapter.submit(rows)
                    }
                    "live_clubs" -> {
                        val stRes = api.getAdminStreams()
                        val comRes = api.getAdminCommunities(q = q)
                        val list = mutableListOf<AdminDisplayItem>()
                        stRes.streams.forEach { s ->
                            val mode = if (s.streamMode == "pvp") "⚔️ PvP" else "● LIVE"
                            val chal = s.challengerUsername?.let { " vs @$it" }.orEmpty()
                            list.add(
                                AdminDisplayItem(
                                    title = "$mode #${s.id} [${s.status}] ${s.title} (@${s.hostUsername}$chal)",
                                    subtitle = "👁 ${s.viewersCount} • Hisob: ${s.hostScore}:${s.challengerScore}",
                                    onClick = { showStreamActionsDialog(s) }
                                )
                            )
                        }
                        stRes.spaces.forEach { sp ->
                            list.add(
                                AdminDisplayItem(
                                    title = "🎙 Space #${sp.id} [${sp.status}] ${sp.title} (@${sp.hostUsername})",
                                    subtitle = "Ishtirokchilar: ${sp.participantsCount}",
                                    onClick = { showSpaceActionsDialog(sp) }
                                )
                            )
                        }
                        comRes.clubs.forEach { c ->
                            list.add(
                                AdminDisplayItem(
                                    title = "${c.iconEmoji} Klub: ${c.name}",
                                    subtitle = "Egasi: @${c.ownerUsername} • A'zolar: ${c.membersCount}",
                                    onClick = { showClubActionsDialog(c) }
                                )
                            )
                        }
                        comRes.groups.forEach { g ->
                            val icon = if (g.kind == "channel") "📢 Kanal" else "👥 Guruh"
                            val badges = buildString {
                                if (g.isVerified) append(" ✓")
                                if (g.isPrivate) append(" 🔐")
                                if (g.isFrozen) append(" 🔒")
                            }
                            list.add(
                                AdminDisplayItem(
                                    title = "$icon: ${g.name}$badges",
                                    subtitle = "Egasi: @${g.ownerUsername} • A'zolar: ${g.membersCount} • Xabarlar: ${g.messagesCount} • 👁 ${g.totalViews}${if (g.slowModeSec > 0) " • ⏱ ${g.slowModeSec}s" else ""}${g.inviteToken?.let { " • Kod: $it" }.orEmpty()}",
                                    onClick = { showGroupActionsDialog(g) }
                                )
                            )
                        }
                        adapter.submit(list)
                    }
                    "finance_system" -> {
                        val payRes = api.getAdminPayments()
                        val sum = payRes.summary
                        val list = mutableListOf<AdminDisplayItem>()
                        list.add(
                            AdminDisplayItem(
                                title = "💳 Jami to'lov: ${sum.totalPaidUzs} so'm",
                                subtitle = "Payme: ${sum.paymePaidUzs} • Click: ${sum.clickPaidUzs} • Donat: ${sum.donationsSumUzs} • Gift: ${sum.giftsSumUzs}",
                                onClick = { showSiteSettingsDialog() }
                            )
                        )
                        payRes.transactions.forEach { tx ->
                            list.add(
                                AdminDisplayItem(
                                    title = "${tx.orderCode} • ${tx.provider.uppercase()} • ${tx.amountUzs} so'm [${tx.status}]",
                                    subtitle = "@${tx.payerUsername} • ${tx.purpose}",
                                    onClick = { showTxActionsDialog(tx) }
                                )
                            )
                        }
                        adapter.submit(list)
                    }
                    "promos" -> {
                        val pRes = api.getAdminPromos()
                        val rows = pRes.promos.map { pr ->
                            val state = if (pr.isActive) "FAOL" else "O'CHIQ"
                            AdminDisplayItem(
                                title = "🎟 ${pr.code} [$state] • ${pr.usedCount}/${pr.maxUses}",
                                subtitle = "${pr.rewardUzs} so'm + ${pr.rewardCoins} 🪙${if (pr.note.isNotBlank()) " • ${pr.note}" else ""}",
                                onClick = { showPromoActionsDialog(pr) }
                            )
                        }
                        adapter.submit(rows)
                    }
                    "audit" -> {
                        val logRes = api.getAdminAuditLogs(limit = 80)
                        val rows = logRes.auditLogs.map { l ->
                            AdminDisplayItem(
                                title = "@${l.adminUsername} → ${l.actionType} (${l.targetType} #${l.targetId})",
                                subtitle = "${l.createdAt} • IP: ${l.ipAddress ?: "-"}",
                                onClick = {}
                            )
                        }
                        adapter.submit(rows)
                    }
                }
            }.onFailure {
                Toast.makeText(this@AdminActivity, it.localizedMessage ?: "Admin yuklash xatoligi", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showReportActionsDialog(r: AdminReportDto) {
        val options = mutableListOf("Hal qilindi (resolved)", "Rad etish (dismissed)")
        if (r.targetType == "post") options.add("Postni o'chirish")
        if (r.targetOwnerId != null && r.targetOwnerId != tokenManager.getUserId()) options.add("Muallifni bloklash")

        AlertDialog.Builder(this)
            .setTitle("Shikoyat #${r.id}")
            .setItems(options.toTypedArray()) { _, idx ->
                val choice = options[idx]
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        when (choice) {
                            "Hal qilindi (resolved)" -> api.resolveReport(request = ResolveReportRequest(r.id, "resolved"))
                            "Rad etish (dismissed)" -> api.resolveReport(request = ResolveReportRequest(r.id, "dismissed"))
                            "Postni o'chirish" -> {
                                api.adminDeletePost(request = PostIdRequest(r.targetId))
                                api.resolveReport(request = ResolveReportRequest(r.id, "resolved"))
                            }
                            "Muallifni bloklash" -> r.targetOwnerId?.let {
                                api.adminToggleBan(request = AdminBanRequest(it, "Shikoyat #${r.id}"))
                            }
                        }
                    }.onSuccess {
                        Toast.makeText(this@AdminActivity, "Amal bajarildi", Toast.LENGTH_SHORT).show()
                        reloadActiveTab()
                    }.onFailure {
                        Toast.makeText(this@AdminActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showUserActionsDialog(u: AdminUserDto) {
        val opts = mutableListOf(
            "🔍 Batafsil ma'lumot",
            "✓ Tasdiq belgisini o'zgartirish",
            "💳 Balans / Karma tuzatish"
        )
        if (u.id != tokenManager.getUserId() && u.role != "admin") {
            opts.add("⚠ Ogohlantirish yuborish")
            opts.add("🔑 Parolni tiklash")
            opts.add("Seanslarni uzish")
            opts.add(if (u.isBanned) "Blokdan chiqarish" else "Foydalanuvchini bloklash")
            opts.add("🗑 Akkauntni o'chirish")
        }

        AlertDialog.Builder(this)
            .setTitle("@${u.username}")
            .setItems(opts.toTypedArray()) { _, idx ->
                when (opts[idx]) {
                    "🔍 Batafsil ma'lumot" -> showUserDetailDialog(u.id)
                    "✓ Tasdiq belgisini o'zgartirish" -> execAdminCall { RetrofitClient.getApiService(tokenManager).adminToggleVerify(request = AdminUserIdRequest(u.id)) }
                    "💳 Balans / Karma tuzatish" -> showAdjustWalletDialog(u)
                    "⚠ Ogohlantirish yuborish" -> showWarnUserDialog(u)
                    "🔑 Parolni tiklash" -> showResetPasswordDialog(u)
                    "Seanslarni uzish" -> execAdminCall { RetrofitClient.getApiService(tokenManager).adminRevokeUserSessions(request = AdminUserIdRequest(u.id)) }
                    "Blokdan chiqarish" -> execAdminCall { RetrofitClient.getApiService(tokenManager).adminToggleBan(request = AdminBanRequest(u.id)) }
                    "Foydalanuvchini bloklash" -> showBanReasonDialog(u)
                    "🗑 Akkauntni o'chirish" -> {
                        AlertDialog.Builder(this)
                            .setTitle("@${u.username} ni o'chirish")
                            .setMessage("Akkaunt va uning barcha postlari o'chiriladi. Tasdiqlaysizmi?")
                            .setPositiveButton("O'chirish") { _, _ ->
                                execAdminCall { RetrofitClient.getApiService(tokenManager).adminDeleteUser(request = AdminUserIdRequest(u.id)) }
                            }
                            .setNegativeButton("Bekor", null)
                            .show()
                    }
                }
            }
            .setNegativeButton("Yopish", null)
            .show()
    }

    private fun showUserDetailDialog(userId: Int) {
        lifecycleScope.launch {
            runCatching { RetrofitClient.getApiService(tokenManager).getAdminUserDetail(userId = userId) }
                .onSuccess { res ->
                    val u = res.user
                    val msg = "Email: ${u.email ?: "-"} ${if (u.emailVerified) "✓" else ""}\n" +
                        "Tel: ${u.phone ?: "-"} ${if (u.phoneVerified) "✓" else ""}\n" +
                        "Hamyon: ${u.walletBalanceUzs} so'm • ${u.coinsBalance} Coins • ⭐ ${u.karmaPoints}\n" +
                        "Postlar: ${u.postsCount} • Izohlar: ${u.commentsCount}\n" +
                        "Obunachilar: ${u.followersCount} • Obuna: ${u.followingCount}\n" +
                        "Donat yuborgan: ${u.donationsSentUzs} so'm • Olgan: ${u.donationsReceivedUzs} so'm\n" +
                        "2FA: ${if (u.twoFactorEnabled) "Ha" else "Yo'q"} • Faol seanslar: ${u.sessionsCount}"
                    AlertDialog.Builder(this@AdminActivity)
                        .setTitle("🔍 @${u.username}")
                        .setMessage(msg)
                        .setPositiveButton("Yopish", null)
                        .show()
                }
                .onFailure {
                    Toast.makeText(this@AdminActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                }
        }
    }

    private fun showCreateUserDialog() {
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 10)
        }
        val etUser = EditText(this).apply { hint = "Username (masalan: ali_uz)" }
        val etEmail = EditText(this).apply { hint = "Email (ixtiyoriy)" }
        val etPhone = EditText(this).apply { hint = "Telefon +998... (ixtiyoriy)" }
        val etPass = EditText(this).apply {
            hint = "Parol (kamida 6 belgi)"
            inputType = android.text.InputType.TYPE_CLASS_TEXT or android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD
        }
        val etWallet = EditText(this).apply {
            hint = "Boshlang'ich UZS"
            setText("0")
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val cbVer = CheckBox(this).apply { text = "Tasdiqlangan (Verified)"; isChecked = true }
        wrap.addView(etUser); wrap.addView(etEmail); wrap.addView(etPhone); wrap.addView(etPass); wrap.addView(etWallet); wrap.addView(cbVer)

        AlertDialog.Builder(this)
            .setTitle("+ Yangi foydalanuvchi")
            .setView(wrap)
            .setPositiveButton("Yaratish") { _, _ ->
                execAdminCall {
                    RetrofitClient.getApiService(tokenManager).adminCreateUser(
                        request = AdminCreateUserRequest(
                            username = etUser.text.toString().trim(),
                            email = etEmail.text.toString().trim(),
                            phone = etPhone.text.toString().trim(),
                            password = etPass.text.toString(),
                            walletUzs = etWallet.text.toString().toLongOrNull() ?: 0L,
                            verified = cbVer.isChecked
                        )
                    )
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showWarnUserDialog(u: AdminUserDto) {
        val et = EditText(this).apply { hint = "Ogohlantirish matni..." }
        AlertDialog.Builder(this)
            .setTitle("⚠ @${u.username} ga ogohlantirish")
            .setView(et)
            .setPositiveButton("Yuborish") { _, _ ->
                val reason = et.text.toString().trim()
                if (reason.length >= 3) {
                    execAdminCall { RetrofitClient.getApiService(tokenManager).adminWarnUser(request = AdminWarnUserRequest(u.id, reason)) }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showResetPasswordDialog(u: AdminUserDto) {
        val et = EditText(this).apply {
            hint = "Yangi parol (kamida 6 belgi)"
            inputType = android.text.InputType.TYPE_CLASS_TEXT or android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD
        }
        AlertDialog.Builder(this)
            .setTitle("🔑 @${u.username} parolini tiklash")
            .setView(et)
            .setPositiveButton("Yangilash") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminResetUserPassword(request = AdminResetPasswordRequest(u.id, et.text.toString())) }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showBanReasonDialog(u: AdminUserDto) {
        val et = EditText(this).apply { hint = "Bloklash sababi (ixtiyoriy)" }
        AlertDialog.Builder(this)
            .setTitle("@${u.username} ni bloklash")
            .setView(et)
            .setPositiveButton("Bloklash") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminToggleBan(request = AdminBanRequest(u.id, et.text.toString().trim())) }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showAdjustWalletDialog(u: AdminUserDto) {
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 10)
        }
        val etUzs = EditText(this).apply { hint = "UZS +/- (masalan: 10000)"; setText("0") }
        val etCoins = EditText(this).apply { hint = "Coins +/- (masalan: 50)"; setText("0") }
        val etKarma = EditText(this).apply { hint = "Karma +/- (masalan: 20)"; setText("0") }
        val etNote = EditText(this).apply { hint = "Izoh (ixtiyoriy)" }
        wrap.addView(etUzs)
        wrap.addView(etCoins)
        wrap.addView(etKarma)
        wrap.addView(etNote)

        AlertDialog.Builder(this)
            .setTitle("@${u.username} — Balans tuzatish")
            .setView(wrap)
            .setPositiveButton("Saqlash") { _, _ ->
                val uzs = etUzs.text.toString().toLongOrNull() ?: 0L
                val coins = etCoins.text.toString().toIntOrNull() ?: 0
                val karma = etKarma.text.toString().toIntOrNull() ?: 0
                val note = etNote.text.toString().trim()
                execAdminCall {
                    RetrofitClient.getApiService(tokenManager).adminAdjustWallet(
                        request = AdminAdjustWalletRequest(u.id, uzs, coins, karma, note)
                    )
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showPostActionsDialog(p: AdminPostDto) {
        val nextStatus = if (p.status == "published") "draft" else "published"
        val toggleLabel = if (p.status == "published") "Yashirish (qoralama)" else "Nashr qilish"
        AlertDialog.Builder(this)
            .setTitle("Post #${p.id} (@${p.username})")
            .setMessage(p.content.take(220))
            .setPositiveButton("Postni o'chirish") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminDeletePost(request = PostIdRequest(p.id)) }
            }
            .setNeutralButton(toggleLabel) { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminSetPostStatus(request = AdminPostStatusRequest(p.id, nextStatus)) }
            }
            .setNegativeButton("Yopish", null)
            .show()
    }

    private fun showCommentActionsDialog(c: AdminCommentDto) {
        AlertDialog.Builder(this)
            .setTitle("Izoh #${c.id} (@${c.username})")
            .setMessage(c.content)
            .setPositiveButton("Izohni o'chirish") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminDeleteComment(request = AdminCommentIdRequest(c.id)) }
            }
            .setNegativeButton("Yopish", null)
            .show()
    }

    private fun showStreamActionsDialog(s: AdminStreamDto) {
        if (s.status != "live") return
        AlertDialog.Builder(this)
            .setTitle("Efir #${s.id}: ${s.title}")
            .setPositiveButton("Efirni tugatish") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminEndStream(request = AdminStreamIdRequest(s.id)) }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showSpaceActionsDialog(sp: AdminSpaceDto) {
        if (sp.status != "live") return
        AlertDialog.Builder(this)
            .setTitle("Space #${sp.id}: ${sp.title}")
            .setPositiveButton("Xonani yopish") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminEndSpace(request = AdminSpaceIdRequest(sp.id)) }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showClubActionsDialog(c: AdminClubDto) {
        AlertDialog.Builder(this)
            .setTitle("Klub: ${c.name}")
            .setPositiveButton("Klubni o'chirish") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminDeleteClub(request = AdminClubIdRequest(c.id)) }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showGroupActionsDialog(g: AdminGroupDto) {
        val opts = arrayOf(
            "⚙ To'liq Sozlamalar / Egalik / Jurnal",
            if (g.isVerified) "Tasdiq belgisini olish" else "✓ Rasmiy Tasdiqlash",
            if (g.isFrozen) "🔓 Muzlatishdan chiqarish" else "🔒 Vaqtincha muzlatish",
            "💬 Xabarlarni ko'rish / o'chirish",
            "🗑 Guruh/Kanalni o'chirish"
        )
        AlertDialog.Builder(this)
            .setTitle("${g.kind}: ${g.name}")
            .setItems(opts) { _, which ->
                when (which) {
                    0 -> showAdminGroupOverviewDialog(g)
                    1 -> execAdminCall { RetrofitClient.getApiService(tokenManager).adminToggleGroupVerify(request = AdminGroupIdRequest(g.id)) }
                    2 -> execAdminCall { RetrofitClient.getApiService(tokenManager).adminToggleGroupFreeze(request = AdminGroupIdRequest(g.id)) }
                    3 -> showAdminGroupMessagesDialog(g)
                    4 -> execAdminCall { RetrofitClient.getApiService(tokenManager).adminDeleteGroup(request = AdminGroupIdRequest(g.id)) }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showAdminGroupOverviewDialog(g: AdminGroupDto) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getAdminGroupOverview(groupId = g.id)
                val full = res.group ?: return@runCatching
                val box = LinearLayout(this@AdminActivity).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(44, 16, 44, 8)
                }
                val etName = EditText(this@AdminActivity).apply { setText(full.name); hint = "Nomi" }
                val etDesc = EditText(this@AdminActivity).apply { setText(full.description.orEmpty()); hint = "Tavsif" }
                val etOwner = EditText(this@AdminActivity).apply { hint = "Yangi egasi (@username, ixtiyoriy)" }
                val etSlow = EditText(this@AdminActivity).apply {
                    setText(full.slowModeSec.toString())
                    hint = "⏱ Slow Mode (soniya)"
                    inputType = android.text.InputType.TYPE_CLASS_NUMBER
                }
                val etBanWords = EditText(this@AdminActivity).apply {
                    setText(full.bannedWords.orEmpty())
                    hint = "🚫 Taqiqlangan so'zlar (vergul bilan)"
                }
                val chkVer = CheckBox(this@AdminActivity).apply { text = "✓ Rasmiy Tasdiqlangan"; isChecked = full.isVerified }
                val chkFrz = CheckBox(this@AdminActivity).apply { text = "🔒 Muzlatilgan"; isChecked = full.isFrozen }
                val chkPrv = CheckBox(this@AdminActivity).apply { text = "🔐 Yopiq (tasdiq talab)"; isChecked = full.isPrivate }
                val tvMeta = TextView(this@AdminActivity).apply {
                    val logsTxt = res.logs.take(5).joinToString("\n") { "• @${it.actorUsername}: ${it.actionType}" }
                    text = "\nA'zolar: ${res.members.size} • Bloklar: ${res.bans.size}\nOxirgi jurnal:\n$logsTxt"
                    textSize = 12f
                }
                listOf(etName, etDesc, etOwner, etSlow, etBanWords, chkVer, chkFrz, chkPrv, tvMeta).forEach { box.addView(it) }

                AlertDialog.Builder(this@AdminActivity)
                    .setTitle("⚙ ${full.name} — Platforma Boshqaruvi")
                    .setView(box)
                    .setPositiveButton("Saqlash") { _, _ ->
                        execAdminCall {
                            api.adminUpdateGroupSettings(
                                request = AdminUpdateGroupSettingsRequest(
                                    groupId = full.id,
                                    name = etName.text.toString().trim(),
                                    description = etDesc.text.toString().trim(),
                                    kind = full.kind,
                                    isVerified = chkVer.isChecked,
                                    isFrozen = chkFrz.isChecked,
                                    isPrivate = chkPrv.isChecked,
                                    slowModeSec = etSlow.text.toString().toIntOrNull() ?: 0,
                                    bannedWords = etBanWords.text.toString().trim(),
                                    transferOwnerUsername = etOwner.text.toString().trim().removePrefix("@")
                                )
                            )
                        }
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@AdminActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showAdminGroupMessagesDialog(g: AdminGroupDto) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getAdminGroupMessages(groupId = g.id)
                if (res.messages.isEmpty()) {
                    Toast.makeText(this@AdminActivity, "Xabarlar yo'q", Toast.LENGTH_SHORT).show()
                    return@runCatching
                }
                val rows = res.messages.map { m ->
                    "@${m.username}: ${m.content.ifBlank { m.fileName ?: "[Media]" }.take(70)}"
                }.toTypedArray()
                AlertDialog.Builder(this@AdminActivity)
                    .setTitle("💬 ${g.name} — O'chirish uchun bosing")
                    .setItems(rows) { _, idx ->
                        val msg = res.messages[idx]
                        execAdminCall {
                            api.adminDeleteGroupMessage(request = GroupDeleteMessageRequest(msg.id))
                        }
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@AdminActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showCreateOfficialGroupDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
        }
        val etName = EditText(this).apply { hint = "Rasmiy kanal/guruh nomi" }
        val etDesc = EditText(this).apply { hint = "Tavsif (ixtiyoriy)" }
        val chkChannel = CheckBox(this).apply {
            text = "📢 Rasmiy Kanal (belgilanmasa — Guruh)"
            isChecked = true
        }
        box.addView(etName)
        box.addView(etDesc)
        box.addView(chkChannel)

        AlertDialog.Builder(this)
            .setTitle("✓ Rasmiy Kanal / Guruh yaratish")
            .setView(box)
            .setPositiveButton("Yaratish") { _, _ ->
                val name = etName.text.toString().trim()
                val desc = etDesc.text.toString().trim()
                val kind = if (chkChannel.isChecked) "channel" else "group"
                if (name.length >= 2) {
                    execAdminCall {
                        RetrofitClient.getApiService(tokenManager)
                            .adminCreateOfficialGroup(request = AdminCreateOfficialGroupRequest(name, desc, kind))
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showTxActionsDialog(tx: AdminPaymentTxDto) {
        if (tx.status != "pending" && tx.status != "prepared") return
        AlertDialog.Builder(this)
            .setTitle("Order ${tx.orderCode}")
            .setMessage("Summa: ${tx.amountUzs} so'm • @${tx.payerUsername}")
            .setPositiveButton("✓ Tasdiqlash") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminApprovePayment(request = AdminTxIdRequest(tx.id)) }
            }
            .setNeutralButton("Bekor qilish") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminCancelPayment(request = AdminTxIdRequest(tx.id)) }
            }
            .setNegativeButton("Yopish", null)
            .show()
    }

    private fun showSiteSettingsDialog() {
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 10)
        }
        val cbReg = CheckBox(this).apply {
            text = "Yangi ro'yxatdan o'tish yoqiq"
            isChecked = currentSettings.registrationEnabled == "1"
        }
        val cbDon = CheckBox(this).apply {
            text = "Donat va Live Sovg'alar yoqiq"
            isChecked = currentSettings.donationsEnabled == "1"
        }
        val cbLive = CheckBox(this).apply {
            text = "Yangi Jonli efirlar yoqiq"
            isChecked = currentSettings.liveEnabled == "1"
        }
        val cbOtp = CheckBox(this).apply {
            text = "Telefon auth: SMS OTP majburiy (aks holda API-siz direct)"
            isChecked = currentSettings.phoneAuthMode == "otp"
        }
        val cbMaint = CheckBox(this).apply {
            text = "🛠 Texnik ishlar rejimi (oddiy post/izohlarni yopish)"
            isChecked = currentSettings.maintenanceMode == "1"
        }
        val etBanned = EditText(this).apply {
            hint = "Taqiqlangan so'zlar (vergul bilan)"
            setText(currentSettings.bannedWords)
        }
        val etBanner = EditText(this).apply {
            hint = "Umumiy e'lon banneri (bo'sh = yopiq)"
            setText(currentSettings.siteAnnouncement)
        }
        wrap.addView(cbReg)
        wrap.addView(cbDon)
        wrap.addView(cbLive)
        wrap.addView(cbOtp)
        wrap.addView(cbMaint)
        wrap.addView(etBanned)
        wrap.addView(etBanner)

        AlertDialog.Builder(this)
            .setTitle("⚙ Platforma sozlamalari")
            .setView(wrap)
            .setPositiveButton("Saqlash") { _, _ ->
                execAdminCall {
                    RetrofitClient.getApiService(tokenManager).adminSaveSettings(
                        request = AdminSaveSettingsRequest(
                            registrationEnabled = cbReg.isChecked,
                            donationsEnabled = cbDon.isChecked,
                            liveEnabled = cbLive.isChecked,
                            maintenanceMode = cbMaint.isChecked,
                            phoneAuthMode = if (cbOtp.isChecked) "otp" else "direct",
                            bannedWords = etBanned.text.toString().trim(),
                            siteAnnouncement = etBanner.text.toString().trim()
                        )
                    )
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showCreatePromoDialog() {
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 10)
        }
        val etCode = EditText(this).apply { hint = "Kod (masalan: BONUS5000)" }
        val etUzs = EditText(this).apply {
            hint = "UZS bonus"
            setText("5000")
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val etCoins = EditText(this).apply {
            hint = "Tanga bonus"
            setText("10")
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val etMax = EditText(this).apply {
            hint = "Max ishlatish soni"
            setText("100")
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        wrap.addView(etCode); wrap.addView(etUzs); wrap.addView(etCoins); wrap.addView(etMax)

        AlertDialog.Builder(this)
            .setTitle("🎟 Promo kod yaratish")
            .setView(wrap)
            .setPositiveButton("Yaratish") { _, _ ->
                execAdminCall {
                    RetrofitClient.getApiService(tokenManager).adminCreatePromo(
                        request = AdminCreatePromoRequest(
                            code = etCode.text.toString().trim().uppercase(),
                            rewardUzs = etUzs.text.toString().toLongOrNull() ?: 0L,
                            rewardCoins = etCoins.text.toString().toIntOrNull() ?: 0,
                            maxUses = etMax.text.toString().toIntOrNull() ?: 100
                        )
                    )
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showPromoActionsDialog(pr: AdminPromoDto) {
        val toggleTxt = if (pr.isActive) "To'xtatish" else "Yoqish"
        AlertDialog.Builder(this)
            .setTitle("🎟 ${pr.code}")
            .setMessage("Bonus: ${pr.rewardUzs} so'm + ${pr.rewardCoins} 🪙\nIshlatildi: ${pr.usedCount}/${pr.maxUses}")
            .setPositiveButton(toggleTxt) { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminTogglePromo(request = AdminPromoIdRequest(pr.id)) }
            }
            .setNeutralButton("O'chirish") { _, _ ->
                execAdminCall { RetrofitClient.getApiService(tokenManager).adminDeletePromo(request = AdminPromoIdRequest(pr.id)) }
            }
            .setNegativeButton("Yopish", null)
            .show()
    }

    private fun showBroadcastDialog() {
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 10)
        }
        val etMsg = EditText(this).apply { hint = "Barcha foydalanuvchilarga xabar..." }
        val cbBanner = CheckBox(this).apply { text = "Yuqori banner sifatida ham o'rnatish" }
        wrap.addView(etMsg)
        wrap.addView(cbBanner)

        AlertDialog.Builder(this)
            .setTitle("📣 Tizimli xabar yuborish")
            .setView(wrap)
            .setPositiveButton("Yuborish") { _, _ ->
                val txt = etMsg.text.toString().trim()
                if (txt.length >= 3) {
                    execAdminCall {
                        RetrofitClient.getApiService(tokenManager).adminBroadcast(
                            request = AdminBroadcastRequest(txt, cbBanner.isChecked)
                        )
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun execAdminCall(block: suspend () -> Any) {
        lifecycleScope.launch {
            runCatching { block() }
                .onSuccess {
                    Toast.makeText(this@AdminActivity, "Muvaffaqiyatli bajarildi", Toast.LENGTH_SHORT).show()
                    reloadActiveTab()
                }
                .onFailure {
                    Toast.makeText(this@AdminActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                }
        }
    }

    private class AdminRowAdapter : RecyclerView.Adapter<AdminRowAdapter.Holder>() {
        private var items: List<AdminDisplayItem> = emptyList()

        fun submit(list: List<AdminDisplayItem>) {
            items = list
            notifyDataSetChanged()
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
            val b = ItemAdminRowBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return Holder(b)
        }

        override fun onBindViewHolder(holder: Holder, position: Int) = holder.bind(items[position])
        override fun getItemCount(): Int = items.size

        inner class Holder(private val b: ItemAdminRowBinding) : RecyclerView.ViewHolder(b.root) {
            fun bind(item: AdminDisplayItem) {
                b.tvAdminRowTitle.text = item.title
                b.tvAdminRowSubtitle.visibility = if (item.subtitle.isBlank()) View.GONE else View.VISIBLE
                b.tvAdminRowSubtitle.text = item.subtitle
                b.root.setOnClickListener { item.onClick() }
            }
        }
    }
}
