package uz.socialmvp.app.ui.profile

import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.view.View
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import coil.load
import coil.transform.CircleCropTransformation
import kotlinx.coroutines.launch
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.AnswerAmaRequest
import uz.socialmvp.app.data.model.AskAmaRequest
import uz.socialmvp.app.data.model.BlockRequest
import uz.socialmvp.app.data.model.BookmarkRequest
import uz.socialmvp.app.data.model.BuyCoinsRequest
import uz.socialmvp.app.data.model.ConfirmSandboxRequest
import uz.socialmvp.app.data.model.CreateNoteRequest
import uz.socialmvp.app.data.model.CreateOrderRequest
import uz.socialmvp.app.data.model.CreatePayoutRequest
import uz.socialmvp.app.data.model.DeleteAmaRequest
import uz.socialmvp.app.data.model.DeletePostRequest
import uz.socialmvp.app.data.model.FollowRequest
import uz.socialmvp.app.data.model.LikeRequest
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.model.PostIdRequest
import uz.socialmvp.app.data.model.ReportRequest
import uz.socialmvp.app.data.model.RespondFollowRequest
import uz.socialmvp.app.data.model.RevokeSessionRequest
import uz.socialmvp.app.data.model.SendSmsCodeRequest
import uz.socialmvp.app.data.model.VerifyEmailRequest
import uz.socialmvp.app.data.model.VerifyPhoneRequest
import uz.socialmvp.app.data.model.VoteNoteRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityProfileBinding
import uz.socialmvp.app.ui.admin.AdminActivity
import uz.socialmvp.app.ui.common.showFullscreenImageViewer
import uz.socialmvp.app.ui.detail.PostDetailActivity
import uz.socialmvp.app.ui.feed.PostAdapter
import uz.socialmvp.app.ui.messages.MessagesActivity
import uz.socialmvp.app.ui.rtc.CallActivity
import uz.socialmvp.app.ui.shop.CoinShopActivity
import uz.socialmvp.app.ui.shop.ShopStyleHelper
import uz.socialmvp.app.util.QrBitmapHelper
import java.io.File

class ProfileActivity : AppCompatActivity() {

    private lateinit var binding: ActivityProfileBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var postAdapter: PostAdapter

    private var targetUserId: Int? = null
    private var targetUsername: String? = null
    private var currentBio: String = ""
    private var posts = mutableListOf<Post>()
    private var pendingAvatarFile: File? = null
    private var pendingAvatarMime: String? = null
    private var reloadOnNextResume: Boolean = false

    private val avatarPicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null) {
                prepareAvatarFile(uri)
            }
        }

    override fun onResume() {
        super.onResume()
        if (reloadOnNextResume) {
            reloadOnNextResume = false
            loadProfile()
        }
    }

    override fun onPause() {
        postAdapter.releasePlayer()
        super.onPause()
    }

    override fun onDestroy() {
        postAdapter.releasePlayer()
        super.onDestroy()
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityProfileBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        val extraId = intent.getIntExtra(EXTRA_USER_ID, 0)
        targetUserId = if (extraId > 0) extraId else null
        targetUsername = intent.getStringExtra(EXTRA_USERNAME)?.takeIf { it.isNotBlank() }

        binding.btnBack.setOnClickListener { finish() }

        postAdapter = PostAdapter(
            onLikeClick = { post -> toggleLike(post.id) },
            onCommentClick = { post ->
                startActivity(
                    Intent(this, PostDetailActivity::class.java)
                        .putExtra(PostDetailActivity.EXTRA_POST_ID, post.id)
                )
            },
            onAuthorClick = {},
            onBookmarkClick = { post -> toggleBookmark(post.id) },
            onDeleteClick = { post -> deletePost(post.id) },
            onPinClick = { post -> togglePinPost(post.id) },
            onPublishDraftClick = { post -> publishDraft(post.id) },
            onAddNoteClick = { post -> promptAddNote(post.id) },
            onVoteNoteClick = { noteId, isHelpful -> voteNote(noteId, isHelpful) }
        )

        binding.recyclerProfilePosts.layoutManager = LinearLayoutManager(this)
        binding.recyclerProfilePosts.adapter = postAdapter

        loadProfile()
    }

    private fun loadProfile() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.getProfile(
                    userId = targetUserId,
                    username = targetUsername,
                    limit = 20,
                    offset = 0
                )
                val user = res.user
                val stats = res.stats
                currentBio = user.bio.orEmpty()

                val verifiedTag = if (user.emailVerified || user.phoneVerified) " ✓" else ""
                val lockTag = if (user.isPrivate) " 🔒" else ""
                val shopBadge = ShopStyleHelper.badgeEmoji(user.equippedBadge)
                val shopBadgeTag = if (shopBadge.isNotEmpty()) " $shopBadge" else ""
                binding.tvProfileBarTitle.text = "@${user.username}"
                binding.tvProfileUsername.text = "@${user.username}$verifiedTag$lockTag$shopBadgeTag"
                binding.tvProfileBio.text = currentBio.ifBlank { "Bio kiritilmagan." }
                val badgesText = (listOfNotNull(user.karmaLevel.takeIf { it.isNotBlank() }) + user.badges).joinToString("  •  ")
                if (badgesText.isNotEmpty()) {
                    binding.tvProfileBadges.visibility = View.VISIBLE
                    binding.tvProfileBadges.text = badgesText
                } else {
                    binding.tvProfileBadges.visibility = View.GONE
                }
                binding.btnProfileQr.setOnClickListener { showQrDialog(user.username) }
                binding.tvPostsCount.text = stats.postsCount.toString()
                binding.tvFollowersCount.text = stats.followersCount.toString()
                binding.tvFollowingCount.text = stats.followingCount.toString()
                binding.tvStats.text =
                    "Postlar: ${stats.postsCount}  •  Obunachilar: ${stats.followersCount}  •  Obunalar: ${stats.followingCount}"

                if (!user.avatarPath.isNullOrBlank()) {
                    val avUrl = RetrofitClient.resolveUrl(user.avatarPath, tokenManager)
                    binding.ivProfileAvatar.load(avUrl) {
                        transformations(CircleCropTransformation())
                        placeholder(uz.socialmvp.app.R.drawable.ic_avatar_default)
                        error(uz.socialmvp.app.R.drawable.ic_avatar_default)
                    }
                    binding.ivProfileAvatar.setOnClickListener {
                        showFullscreenImageViewer(avUrl, "@${user.username}")
                    }
                } else {
                    binding.ivProfileAvatar.setImageResource(uz.socialmvp.app.R.drawable.ic_avatar_default)
                    binding.ivProfileAvatar.setOnClickListener(null)
                }
                ShopStyleHelper.applyAvatarFrame(binding.ivProfileAvatar, user.equippedFrame, borderDp = 3)

                if (stats.isSelf) {
                    tokenManager.setEquippedFrame(user.equippedFrame)
                    tokenManager.setEquippedBadge(user.equippedBadge)
                    binding.otherActionsRow.visibility = View.GONE
                    binding.btnEditProfile.visibility = View.VISIBLE
                    binding.btnVerifyEmail.visibility = if (!user.email.isNullOrBlank() && !user.emailVerified) View.VISIBLE else View.GONE
                    binding.btnVerifyPhone.visibility = if (!user.phoneVerified) View.VISIBLE else View.GONE
                    binding.btnVerifyPhone.setOnClickListener { startPhoneVerification(user.phone) }
                    binding.btnToggle2fa.visibility = View.VISIBLE
                    binding.btnToggle2fa.text = if (user.twoFactorEnabled) "2FA: Yoqiq" else "2FA: O'chiq"
                    binding.btnToggle2fa.setOnClickListener { toggleTwoFactor() }
                    binding.btnEditProfile.setOnClickListener { showEditProfileDialog() }
                    binding.btnVerifyEmail.setOnClickListener { startEmailVerification() }

                    binding.selfToolsRow.visibility = View.VISIBLE
                    binding.btnTogglePrivate.text = if (user.isPrivate) "🔒 Yopiq" else "🌐 Ochiq"
                    binding.btnTogglePrivate.setOnClickListener { togglePrivate() }
                    binding.btnFollowRequests.text =
                        if (stats.pendingRequestsCount > 0) "So'rov (${stats.pendingRequestsCount})" else "So'rovlar"
                    binding.btnFollowRequests.setOnClickListener { showFollowRequestsDialog() }
                    binding.btnAnalytics.setOnClickListener { showAnalyticsDialog() }
                    binding.btnSessions.setOnClickListener { showSessionsDialog() }
                    binding.btnVipSettings.text =
                        if (user.vipMonthlyUzs > 0) "👑 VIP: ${user.vipMonthlyUzs} so'm" else "👑 VIP narxi"
                    binding.btnVipSettings.setOnClickListener { showVipPriceDialog(user.vipMonthlyUzs) }
                    binding.btnPayouts.setOnClickListener { showPayoutDialog() }
                    binding.btnAskAma.visibility = View.GONE
                    binding.btnAmaInbox.visibility = View.VISIBLE
                    binding.btnAmaInbox.text = if (stats.unansweredAmasCount > 0) "🎭 AMA (${stats.unansweredAmasCount})" else "🎭 AMA"
                    binding.btnAmaInbox.setOnClickListener { showAmaInboxDialog(user.id) }
                    binding.btnProfileWallet.visibility = View.VISIBLE
                    binding.btnProfileWallet.text = "💳 ${user.walletBalanceUzs} so'm"
                    binding.btnProfileWallet.setOnClickListener { showWalletDialog() }
                    binding.btnAdminPanel.visibility = if (user.role == "admin") View.VISIBLE else View.GONE
                    binding.btnAdminPanel.setOnClickListener {
                        startActivity(Intent(this@ProfileActivity, AdminActivity::class.java))
                    }
                    tokenManager.saveRole(user.role)
                } else {
                    binding.btnEditProfile.visibility = View.GONE
                    binding.btnVerifyEmail.visibility = View.GONE
                    binding.btnVerifyPhone.visibility = View.GONE
                    binding.btnToggle2fa.visibility = View.GONE
                    binding.selfToolsRow.visibility = View.GONE
                    binding.btnAmaInbox.visibility = View.GONE
                    binding.btnProfileWallet.visibility = View.GONE
                    binding.btnAdminPanel.visibility = View.GONE
                    binding.btnAskAma.visibility = View.VISIBLE
                    binding.btnAskAma.setOnClickListener { showAskAmaDialog(user.id, user.username) }
                    binding.otherActionsRow.visibility = View.VISIBLE
                    binding.btnFollow.text = when {
                        stats.isFollowing -> "Obunadasiz"
                        stats.hasPendingRequest -> "So'rov yuborildi"
                        else -> "Obuna bo'lish"
                    }
                    binding.btnBlockUser.text = if (stats.isBlocked) "Blokdan chiqarish" else "Bloklash"

                    binding.btnFollow.setOnClickListener { toggleFollow(user.id) }
                    binding.btnMessageUser.setOnClickListener {
                        startActivity(
                            Intent(this@ProfileActivity, MessagesActivity::class.java)
                                .putExtra(MessagesActivity.EXTRA_USER_ID, user.id)
                        )
                    }
                    binding.btnCallAudio.setOnClickListener {
                        startActivity(
                            Intent(this@ProfileActivity, CallActivity::class.java)
                                .putExtra(CallActivity.EXTRA_ROLE, "caller")
                                .putExtra(CallActivity.EXTRA_CALL_TYPE, "audio")
                                .putExtra(CallActivity.EXTRA_USER_ID, user.id)
                                .putExtra(CallActivity.EXTRA_PEER_NAME, user.username)
                        )
                    }
                    binding.btnCallVideo.setOnClickListener {
                        startActivity(
                            Intent(this@ProfileActivity, CallActivity::class.java)
                                .putExtra(CallActivity.EXTRA_ROLE, "caller")
                                .putExtra(CallActivity.EXTRA_CALL_TYPE, "video")
                                .putExtra(CallActivity.EXTRA_USER_ID, user.id)
                                .putExtra(CallActivity.EXTRA_PEER_NAME, user.username)
                        )
                    }
                    binding.btnBlockUser.setOnClickListener { toggleBlock(user.id) }
                    binding.btnReportUser.setOnClickListener { reportUser(user.id) }
                    if (user.vipMonthlyUzs > 0) {
                        binding.btnSubscribeVip.visibility = View.VISIBLE
                        binding.btnSubscribeVip.text = if (user.isVipSubscribed) {
                            "✓ VIP obuna faol (${user.vipMonthlyUzs} so'm)"
                        } else {
                            "👑 VIP Obuna — ${user.vipMonthlyUzs} so'm / oy"
                        }
                        binding.btnSubscribeVip.setOnClickListener {
                            if (user.isVipSubscribed) {
                                Toast.makeText(this@ProfileActivity, "Siz ushbu muallifning VIP a'zosisiz", Toast.LENGTH_SHORT).show()
                            } else {
                                confirmSubscribeVip(user.id, user.username, user.vipMonthlyUzs)
                            }
                        }
                    } else {
                        binding.btnSubscribeVip.visibility = View.GONE
                    }
                }

                if (!stats.canViewPosts) {
                    binding.tvPrivateNotice.visibility = View.VISIBLE
                    binding.tvProfileEmpty.visibility = View.GONE
                    binding.recyclerProfilePosts.visibility = View.GONE
                    posts.clear()
                    postAdapter.submitList(emptyList())
                } else {
                    binding.tvPrivateNotice.visibility = View.GONE
                    binding.recyclerProfilePosts.visibility = View.VISIBLE
                    posts = res.posts.toMutableList()
                    postAdapter.submitList(posts.toList())
                    binding.tvProfileEmpty.visibility = if (posts.isEmpty()) View.VISIBLE else View.GONE
                }
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun toggleTwoFactor() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.toggle2fa()
                binding.btnToggle2fa.text = if (res.twoFactorEnabled) "2FA: Yoqiq" else "2FA: O'chiq"
                Toast.makeText(this@ProfileActivity, res.message ?: "Yangilandi", Toast.LENGTH_SHORT).show()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun startEmailVerification() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.sendVerification()
                val msg = (res.message ?: "Kod yuborildi") + (res.devCode?.let { " (Kod: $it)" } ?: "")
                Toast.makeText(this@ProfileActivity, msg, Toast.LENGTH_LONG).show()

                val etCode = EditText(this@ProfileActivity).apply { hint = "6 xonali kod" }
                AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("Emailni tasdiqlash")
                    .setView(etCode)
                    .setPositiveButton("Tasdiqlash") { _, _ ->
                        val code = etCode.text.toString().trim()
                        lifecycleScope.launch {
                            try {
                                val v = api.verifyEmail(request = VerifyEmailRequest(code))
                                Toast.makeText(this@ProfileActivity, v.message ?: "Tasdiqlandi", Toast.LENGTH_SHORT).show()
                                loadProfile()
                            } catch (ex: Exception) {
                                Toast.makeText(this@ProfileActivity, ex.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                    .setNegativeButton("Bekor", null)
                    .show()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun startPhoneVerification(existingPhone: String?) {
        val etPhone = EditText(this).apply {
            hint = "+998 90 123 45 67"
            setText(existingPhone.orEmpty())
        }
        AlertDialog.Builder(this)
            .setTitle("Telefon raqamni tasdiqlash")
            .setView(etPhone)
            .setPositiveButton("SMS kod olish") { _, _ ->
                val phone = etPhone.text.toString().trim()
                if (phone.isEmpty()) return@setPositiveButton
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.sendSmsCode(request = SendSmsCodeRequest(phone, "verify_phone"))
                        val msg = (res.message ?: "SMS yuborildi") + (res.devCode?.let { " (Test: $it)" } ?: "")
                        Toast.makeText(this@ProfileActivity, msg, Toast.LENGTH_LONG).show()
                        val etCode = EditText(this@ProfileActivity).apply { hint = "6 xonali SMS kod" }
                        AlertDialog.Builder(this@ProfileActivity)
                            .setTitle("SMS kodni kiriting")
                            .setView(etCode)
                            .setPositiveButton("Tasdiqlash") { _, _ ->
                                val code = etCode.text.toString().trim()
                                lifecycleScope.launch {
                                    runCatching {
                                        val v = api.verifyPhone(request = VerifyPhoneRequest(phone, code))
                                        Toast.makeText(this@ProfileActivity, v.message ?: "Tasdiqlandi", Toast.LENGTH_SHORT).show()
                                        loadProfile()
                                    }.onFailure {
                                        Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                                    }
                                }
                            }
                            .setNegativeButton("Bekor", null)
                            .show()
                    }.onFailure {
                        Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun togglePrivate() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.togglePrivate()
                Toast.makeText(this@ProfileActivity, res.message ?: "Saqlandi", Toast.LENGTH_SHORT).show()
                loadProfile()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showFollowRequestsDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.getFollowRequests()
                if (res.requests.isEmpty()) {
                    Toast.makeText(this@ProfileActivity, "Kutilayotgan obuna so'rovlari yo'q", Toast.LENGTH_SHORT).show()
                    return@launch
                }
                val labels = res.requests.map {
                    val bio = it.bio?.take(40).orEmpty()
                    if (bio.isNotBlank()) "@${it.username} — $bio" else "@${it.username}"
                }.toTypedArray()
                AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("Obuna so'rovlari")
                    .setItems(labels) { _, idx ->
                        val item = res.requests[idx]
                        AlertDialog.Builder(this@ProfileActivity)
                            .setTitle("@${item.username}")
                            .setMessage("Obuna so'rovini tasdiqlaysizmi?")
                            .setPositiveButton("Qabul qilish") { _, _ ->
                                respondToRequest(item.userId, true)
                            }
                            .setNegativeButton("Rad etish") { _, _ ->
                                respondToRequest(item.userId, false)
                            }
                            .setNeutralButton("Bekor", null)
                            .show()
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun respondToRequest(userId: Int, accept: Boolean) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.respondFollowRequest(request = RespondFollowRequest(userId, accept))
                Toast.makeText(this@ProfileActivity, res.message ?: "Bajarildi", Toast.LENGTH_SHORT).show()
                loadProfile()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showAnalyticsDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val a = api.getAnalytics().analytics
                val topLines = if (a.topPosts.isEmpty()) {
                    "Hozircha postlar yo'q."
                } else {
                    a.topPosts.joinToString("\n") {
                        "• \"${it.preview}\" — 👁 ${it.viewsCount}, ❤ ${it.likesCount}"
                    }
                }
                val summary = """
                    Daraja: ${a.karmaLevel.ifBlank { "Boshlovchi" }}
                    Karma: ✨ ${a.karmaPoints}  |  Streak: 🔥 ${a.streakDays} kun
                    Nashr etilgan postlar: ${a.publishedCount}
                    Qoralamalar: ${a.draftsCount}  |  Rejali: ${a.scheduledCount}
                    Jami ko'rishlar: 👁 ${a.totalViews}
                    Layklar: ❤ ${a.totalLikes}  |  Izohlar: 💬 ${a.totalComments}  |  Repostlar: 🔁 ${a.totalReposts}
                    AMA javoblar: 🎭 ${a.amaAnsweredCount}  |  Obunachilar: ${a.followersCount}

                    Eng ko'p ko'rilgan postlar:
                    $topLines
                """.trimIndent()
                val tv = TextView(this@ProfileActivity).apply {
                    text = summary
                    setPadding(48, 24, 48, 16)
                    textSize = 14f
                }
                AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("📊 Profil statistikasi")
                    .setView(tv)
                    .setPositiveButton("Yopish", null)
                    .show()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showQrDialog(username: String) {
        val url = RetrofitClient.resolveUrl("profile.html?username=$username", tokenManager)
        val bmp = QrBitmapHelper.generateQrBitmap(url, 480)
        val iv = ImageView(this).apply {
            setImageBitmap(bmp)
            adjustViewBounds = true
            setPadding(36, 24, 36, 12)
        }
        AlertDialog.Builder(this)
            .setTitle("📲 @$username QR-kodi")
            .setView(iv)
            .setPositiveButton("Yopish", null)
            .show()
    }

    private fun showAskAmaDialog(userId: Int, username: String) {
        val et = EditText(this).apply { hint = "Anonim savolingizni yozing..." }
        AlertDialog.Builder(this)
            .setTitle("🎭 @$username ga anonim savol")
            .setView(et)
            .setPositiveButton("Yuborish") { _, _ ->
                val q = et.text.toString().trim()
                if (q.length < 4) {
                    Toast.makeText(this, "Kamida 4 belgi kiriting", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.askAma(request = AskAmaRequest(userId, q))
                        Toast.makeText(this@ProfileActivity, res.message ?: "Yuborildi", Toast.LENGTH_SHORT).show()
                    }.onFailure {
                        Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showAmaInboxDialog(userId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getAma(userId)
                if (res.inbox.isEmpty()) {
                    Toast.makeText(this@ProfileActivity, "Javobsiz anonim savollar yo'q", Toast.LENGTH_SHORT).show()
                    return@launch
                }
                val labels = res.inbox.map { "❓ ${it.questionText}" }.toTypedArray()
                AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("🎭 Anonim Savol-Javob")
                    .setItems(labels) { _, idx ->
                        val q = res.inbox[idx]
                        val etAns = EditText(this@ProfileActivity).apply { hint = "Javobingiz..." }
                        AlertDialog.Builder(this@ProfileActivity)
                            .setTitle("❓ ${q.questionText}")
                            .setView(etAns)
                            .setPositiveButton("Javob + Lentaga post") { _, _ ->
                                val ans = etAns.text.toString().trim()
                                if (ans.isNotEmpty()) {
                                    lifecycleScope.launch {
                                        runCatching {
                                            val ar = api.answerAma(request = AnswerAmaRequest(q.id, ans, true))
                                            Toast.makeText(this@ProfileActivity, ar.message ?: "Joylandi", Toast.LENGTH_SHORT).show()
                                            loadProfile()
                                        }
                                    }
                                }
                            }
                            .setNegativeButton("O'chirish") { _, _ ->
                                lifecycleScope.launch {
                                    runCatching {
                                        api.deleteAma(request = DeleteAmaRequest(q.id))
                                        loadProfile()
                                    }
                                }
                            }
                            .setNeutralButton("Bekor", null)
                            .show()
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }
        }
    }

    private fun showSessionsDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.getSessions()
                if (res.sessions.isEmpty()) {
                    Toast.makeText(this@ProfileActivity, "Faol seanslar topilmadi", Toast.LENGTH_SHORT).show()
                    return@launch
                }
                val labels = res.sessions.map { s ->
                    val cur = if (s.isCurrent) "[Joriy] " else ""
                    val dev = s.deviceLabel.ifBlank { "Qurilma" }.take(36)
                    "$cur$dev (${s.ipAddress})\nOxirgi: ${s.lastUsedAt}"
                }.toTypedArray()
                AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("📱 Faol seanslar")
                    .setItems(labels) { _, idx ->
                        val s = res.sessions[idx]
                        if (s.isCurrent) {
                            Toast.makeText(this@ProfileActivity, "Joriy seansni bu yerdan o'chirib bo'lmaydi", Toast.LENGTH_SHORT).show()
                            return@setItems
                        }
                        lifecycleScope.launch {
                            runCatching {
                                val r = api.revokeSession(request = RevokeSessionRequest(sessionId = s.id))
                                Toast.makeText(this@ProfileActivity, r.message ?: "Seans tugatildi", Toast.LENGTH_SHORT).show()
                                showSessionsDialog()
                            }.onFailure {
                                Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                    .setNeutralButton("Boshqalarni tugatish") { _, _ ->
                        lifecycleScope.launch {
                            runCatching {
                                val r = api.revokeSession(request = RevokeSessionRequest(otherOnly = true))
                                Toast.makeText(this@ProfileActivity, r.message ?: "Tugatildi", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun togglePinPost(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.pinPost(request = PostIdRequest(postId))
                Toast.makeText(this@ProfileActivity, res.message ?: "Saqlandi", Toast.LENGTH_SHORT).show()
                loadProfile()
            }
        }
    }

    private fun publishDraft(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                api.publishDraft(request = PostIdRequest(postId))
                Toast.makeText(this@ProfileActivity, "Post nashr etildi", Toast.LENGTH_SHORT).show()
                loadProfile()
            }
        }
    }

    private fun promptAddNote(postId: Int) {
        val et = EditText(this).apply { hint = "Kontekst eslatmasi (Subtext)..." }
        AlertDialog.Builder(this)
            .setTitle("📝 Subtext qo'shish")
            .setView(et)
            .setPositiveButton("Yuborish") { _, _ ->
                val text = et.text.toString().trim()
                if (text.length < 5) {
                    Toast.makeText(this, "Kamida 5 belgi yozing", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.createNote(request = CreateNoteRequest(postId, text))
                        posts = posts.map {
                            if (it.id == res.postId) it.copy(contextNotes = res.contextNotes) else it
                        }.toMutableList()
                        postAdapter.submitList(posts.toList())
                        Toast.makeText(this@ProfileActivity, res.message ?: "Subtext qo'shildi", Toast.LENGTH_SHORT).show()
                    }.onFailure {
                        Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun voteNote(noteId: Int, isHelpful: Boolean) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.voteNote(request = VoteNoteRequest(noteId, isHelpful))
                posts = posts.map {
                    if (it.id == res.postId) it.copy(contextNotes = res.contextNotes) else it
                }.toMutableList()
                postAdapter.submitList(posts.toList())
            }
        }
    }

    private fun toggleFollow(userId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.toggleFollow(FollowRequest(userId))
                binding.btnFollow.text = when {
                    res.following -> "Obunadasiz"
                    res.requested -> "So'rov yuborildi"
                    else -> "Obuna bo'lish"
                }
                loadProfile()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun toggleBlock(userId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.toggleBlock(request = BlockRequest(userId))
                Toast.makeText(this@ProfileActivity, res.message ?: "Bajarildi", Toast.LENGTH_SHORT).show()
                loadProfile()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun reportUser(userId: Int) {
        val et = EditText(this).apply { hint = "Shikoyat sababi" }
        AlertDialog.Builder(this)
            .setTitle("Foydalanuvchi ustidan shikoyat")
            .setView(et)
            .setPositiveButton("Yuborish") { _, _ ->
                val reason = et.text.toString().trim()
                if (reason.length >= 3) {
                    val api = RetrofitClient.getApiService(tokenManager)
                    lifecycleScope.launch {
                        try {
                            val res = api.submitReport(ReportRequest("user", userId, reason))
                            Toast.makeText(this@ProfileActivity, res.message ?: "Yuborildi", Toast.LENGTH_SHORT).show()
                        } catch (e: Exception) {
                            Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                        }
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showEditProfileDialog() {
        val container = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val etBio = EditText(this).apply {
            hint = "Bio (max 300 belgi)"
            setText(currentBio)
        }
        val btnPickAvatar = android.widget.Button(this).apply {
            text = "Avatar tanlash"
            setOnClickListener { avatarPicker.launch("image/*") }
        }
        container.addView(etBio)
        container.addView(btnPickAvatar)

        AlertDialog.Builder(this)
            .setTitle("Profilni tahrirlash")
            .setView(container)
            .setPositiveButton("Saqlash") { _, _ ->
                saveProfile(etBio.text.toString().trim())
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun prepareAvatarFile(uri: Uri) {
        val mime = contentResolver.getType(uri) ?: "image/jpeg"
        if (mime !in listOf("image/jpeg", "image/png", "image/webp")) {
            Toast.makeText(this, "Faqat JPG, PNG yoki WEBP tanlang", Toast.LENGTH_SHORT).show()
            return
        }
        val ext = if (mime == "image/png") "png" else if (mime == "image/webp") "webp" else "jpg"
        val temp = File(cacheDir, "avatar_${System.currentTimeMillis()}.$ext")
        contentResolver.openInputStream(uri)?.use { input ->
            temp.outputStream().use { out -> input.copyTo(out) }
        }
        if (temp.length() > 3 * 1024 * 1024) {
            temp.delete()
            Toast.makeText(this, "Avatar 3 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
            return
        }
        pendingAvatarFile = temp
        pendingAvatarMime = mime
        Toast.makeText(this, "Avatar tanlandi, Saqlash tugmasini bosing", Toast.LENGTH_SHORT).show()
    }

    private fun saveProfile(bio: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val bioBody = bio.toRequestBody("text/plain".toMediaType())
                val removeBody = "0".toRequestBody("text/plain".toMediaType())
                val avatarPart = pendingAvatarFile?.let { file ->
                    MultipartBody.Part.createFormData(
                        "avatar",
                        file.name,
                        file.asRequestBody((pendingAvatarMime ?: "image/jpeg").toMediaTypeOrNull())
                    )
                }
                api.updateProfile(bio = bioBody, removeAvatar = removeBody, avatar = avatarPart)
                pendingAvatarFile = null
                pendingAvatarMime = null
                loadProfile()
                Toast.makeText(this@ProfileActivity, "Profil yangilandi", Toast.LENGTH_SHORT).show()
            } catch (e: Exception) {
                Toast.makeText(this@ProfileActivity, e.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun toggleLike(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.toggleLike(LikeRequest(postId))
                posts = posts.map {
                    if (it.id == postId) it.copy(isLiked = res.liked, likesCount = res.likesCount) else it
                }.toMutableList()
                postAdapter.submitList(posts.toList())
            } catch (_: Exception) {
            }
        }
    }

    private fun toggleBookmark(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.toggleBookmark(BookmarkRequest(postId))
                posts = posts.map {
                    if (it.id == postId) it.copy(isBookmarked = res.bookmarked) else it
                }.toMutableList()
                postAdapter.submitList(posts.toList())
            } catch (_: Exception) {
            }
        }
    }

    private fun showWalletDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val w = api.getWallet()
                val wrap = LinearLayout(this@ProfileActivity).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(40, 16, 40, 8)
                }
                val etAmt = EditText(this@ProfileActivity).apply {
                    hint = "To'ldirish summasi (so'm)"
                    setText("10000")
                    inputType = android.text.InputType.TYPE_CLASS_NUMBER
                }
                val etPromo = EditText(this@ProfileActivity).apply {
                    hint = "🎟 Promo kod (ixtiyoriy, masalan: YANGIYIL)"
                }
                val btnShopLink = android.widget.Button(this@ProfileActivity, null, android.R.attr.borderlessButtonStyle).apply {
                    text = "🪙 Tanga do'koni — ramka va nishonlar →"
                    isAllCaps = false
                    setTextColor(androidx.core.content.ContextCompat.getColor(this@ProfileActivity, uz.socialmvp.app.R.color.brand_primary))
                    setBackgroundResource(uz.socialmvp.app.R.drawable.bg_chip_soft)
                }
                val btnPayoutLink = android.widget.Button(this@ProfileActivity, null, android.R.attr.borderlessButtonStyle).apply {
                    text = "💸 Kartaga pul yechish (Uzcard / Humo) →"
                    isAllCaps = false
                    setTextColor(androidx.core.content.ContextCompat.getColor(this@ProfileActivity, uz.socialmvp.app.R.color.success_text))
                    setBackgroundResource(uz.socialmvp.app.R.drawable.bg_chip_soft)
                }
                wrap.addView(etAmt)
                wrap.addView(etPromo)
                wrap.addView(btnShopLink)
                wrap.addView(btnPayoutLink)
                val walletDialog = AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("💳 Hamyon: ${w.walletBalanceUzs} so'm • ${w.coinsBalance} 🪙")
                    .setMessage("Jonli sovg'alardan: ${w.giftsEarnedUzs} so'm\nSummani kiriting (Payme/Click) yoki Promo kodni faollashtiring:")
                    .setView(wrap)
                    .setPositiveButton("Payme / Click") { _, _ ->
                        startWalletTopup("payme", etAmt.text.toString().toLongOrNull() ?: 10000L)
                    }
                    .setNeutralButton("🎟 Promo") { _, _ ->
                        val code = etPromo.text.toString().trim().uppercase()
                        if (code.length >= 3) {
                            lifecycleScope.launch {
                                runCatching {
                                    val r = api.redeemPromo(request = uz.socialmvp.app.data.model.RedeemPromoRequest(code))
                                    Toast.makeText(this@ProfileActivity, r.message ?: "Promo faollashtirildi!", Toast.LENGTH_SHORT).show()
                                    loadProfile()
                                }.onFailure {
                                    Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
                                }
                            }
                        } else {
                            startWalletTopup("click", etAmt.text.toString().toLongOrNull() ?: 10000L)
                        }
                    }
                    .setNegativeButton("+50 🪙 olish") { _, _ ->
                        lifecycleScope.launch {
                            runCatching {
                                val r = api.buyCoins(request = BuyCoinsRequest(50))
                                Toast.makeText(this@ProfileActivity, r.message ?: "Tangalar olindi!", Toast.LENGTH_SHORT).show()
                                loadProfile()
                            }.onFailure {
                                Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Mablag' yetarli emas", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                    .create()
                btnShopLink.setOnClickListener {
                    walletDialog.dismiss()
                    reloadOnNextResume = true
                    startActivity(Intent(this@ProfileActivity, CoinShopActivity::class.java))
                }
                btnPayoutLink.setOnClickListener {
                    walletDialog.dismiss()
                    showPayoutDialog()
                }
                walletDialog.show()
            }.onFailure {
                Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showVipPriceDialog(currentPrice: Long) {
        val etPrice = EditText(this).apply {
            hint = "Oylik VIP narxi (so'm), masalan 25000 (0 = o'chiq)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
            if (currentPrice > 0) setText(currentPrice.toString())
        }
        val wrap = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
            addView(etPrice)
        }
        AlertDialog.Builder(this)
            .setTitle("👑 VIP Fan Club narxi")
            .setMessage("Obunachilar sizning yopiq VIP postlaringizga 30 kun kirish uchun to'laydigan oylik narxni belgilang (5 000 — 5 000 000 so'm yoki 0 = o'chiq):")
            .setView(wrap)
            .setPositiveButton("Saqlash") { _, _ ->
                val price = etPrice.text.toString().toLongOrNull() ?: 0L
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.setVipPriceOrSubscribe(
                            request = mapOf("sub_action" to "set_price", "vip_monthly_uzs" to price)
                        )
                        Toast.makeText(this@ProfileActivity, res.message ?: "VIP narxi yangilandi", Toast.LENGTH_SHORT).show()
                        loadProfile()
                    }.onFailure { err ->
                        Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun confirmSubscribeVip(creatorId: Int, username: String, priceUzs: Long) {
        AlertDialog.Builder(this)
            .setTitle("👑 @$username VIP obunasi")
            .setMessage("Hamyoningizdan $priceUzs so'm yechib, 30 kunlik barcha VIP postlarga ruxsat olasizmi?")
            .setPositiveButton("Obuna bo'lish") { _, _ ->
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.setVipPriceOrSubscribe(
                            request = mapOf("sub_action" to "subscribe", "creator_id" to creatorId)
                        )
                        Toast.makeText(this@ProfileActivity, res.message ?: "VIP faollashtirildi!", Toast.LENGTH_SHORT).show()
                        loadProfile()
                    }.onFailure { err ->
                        Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showPayoutDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val w = api.getWallet()
                val historyRes = runCatching { api.getMyPayouts() }.getOrNull()
                val wrap = LinearLayout(this@ProfileActivity).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(44, 16, 44, 8)
                }
                val etAmount = EditText(this@ProfileActivity).apply {
                    hint = "Summa (min 10 000 so'm)"
                    inputType = android.text.InputType.TYPE_CLASS_NUMBER
                }
                val etCard = EditText(this@ProfileActivity).apply {
                    hint = "16 xonali karta raqami (8600 / 9860...)"
                    inputType = android.text.InputType.TYPE_CLASS_NUMBER
                }
                val etHolder = EditText(this@ProfileActivity).apply {
                    hint = "Karta egasining ism-familiyasi"
                }
                wrap.addView(etAmount)
                wrap.addView(etCard)
                wrap.addView(etHolder)

                val list = historyRes?.payouts.orEmpty()
                if (list.isNotEmpty()) {
                    val tvHist = TextView(this@ProfileActivity).apply {
                        text = "\nSo'nggi so'rovlar:\n" + list.take(5).joinToString("\n") { p ->
                            val stIcon = when (p.status) {
                                "approved" -> "✅"
                                "rejected" -> "❌"
                                else -> "🕒"
                            }
                            "$stIcon ${p.amountUzs} so'm • ${p.cardNumber} (${p.status})"
                        }
                        textSize = 12f
                    }
                    wrap.addView(tvHist)
                }

                AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("💸 Kartaga pul yechish • Balans: ${w.walletBalanceUzs} so'm")
                    .setMessage("Uzcard yoki Humo karta ma'lumotlarini kiriting (minimal 10 000 so'm):")
                    .setView(wrap)
                    .setPositiveButton("So'rov yuborish") { _, _ ->
                        val amt = etAmount.text.toString().toLongOrNull() ?: 0L
                        val card = etCard.text.toString().trim()
                        val holder = etHolder.text.toString().trim()
                        lifecycleScope.launch {
                            runCatching {
                                val res = api.createPayout(
                                    request = CreatePayoutRequest(
                                        amountUzs = amt,
                                        cardNumber = card,
                                        cardHolder = holder
                                    )
                                )
                                Toast.makeText(
                                    this@ProfileActivity,
                                    res.message ?: "Pul yechish so'rovi yuborildi!",
                                    Toast.LENGTH_LONG
                                ).show()
                                loadProfile()
                            }.onFailure { err ->
                                Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }.onFailure { err ->
                Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun startWalletTopup(provider: String, amountUzs: Long) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val order = api.createPaymentOrder(
                    request = CreateOrderRequest(
                        provider = provider,
                        purpose = "wallet_topup",
                        amountUzs = amountUzs
                    )
                )
                if (!order.checkoutUrl.isNullOrBlank()) {
                    startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(order.checkoutUrl)))
                }
                if (order.sandboxMode) {
                    AlertDialog.Builder(this@ProfileActivity)
                        .setTitle("${provider.uppercase()} Test To'lov")
                        .setMessage("Buyurtma: ${order.transaction.orderCode}\nSumma: ${order.transaction.amountUzs} so'm")
                        .setPositiveButton("Tasdiqlash") { _, _ ->
                            lifecycleScope.launch {
                                runCatching {
                                    val res = api.confirmSandboxPayment(request = ConfirmSandboxRequest(order.transaction.orderCode))
                                    Toast.makeText(this@ProfileActivity, res.message ?: "Balans to'ldirildi!", Toast.LENGTH_SHORT).show()
                                    loadProfile()
                                }
                            }
                        }
                        .setNegativeButton("Bekor", null)
                        .show()
                }
            }.onFailure {
                Toast.makeText(this@ProfileActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun deletePost(postId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                api.deletePost(request = DeletePostRequest(postId))
                posts.removeAll { it.id == postId }
                postAdapter.submitList(posts.toList())
            } catch (_: Exception) {
            }
        }
    }

    companion object {
        const val EXTRA_USER_ID = "extra_user_id"
        const val EXTRA_USERNAME = "extra_username"
    }
}
