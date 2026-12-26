package uz.socialmvp.app.ui.profile

import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import com.google.gson.GsonBuilder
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
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.AnswerAmaRequest
import uz.socialmvp.app.data.model.AskAmaRequest
import uz.socialmvp.app.data.model.BlockRequest
import uz.socialmvp.app.data.model.BookmarkCollectionDto
import uz.socialmvp.app.data.model.BookmarkRequest
import uz.socialmvp.app.data.model.VerificationRequestBody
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
import uz.socialmvp.app.data.model.ProfileStats
import uz.socialmvp.app.data.model.ReportRequest
import uz.socialmvp.app.data.model.RespondFollowRequest
import uz.socialmvp.app.data.model.RevokeSessionRequest
import uz.socialmvp.app.data.model.SendSmsCodeRequest
import uz.socialmvp.app.data.model.User
import uz.socialmvp.app.data.model.VerifyEmailRequest
import uz.socialmvp.app.data.model.VerifyPhoneRequest
import uz.socialmvp.app.data.model.VoteNoteRequest
import uz.socialmvp.app.data.model.WalletTransferRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityProfileBinding
import uz.socialmvp.app.ui.admin.AdminActivity
import uz.socialmvp.app.ui.common.GlobalAudioManager
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.showFullscreenImageViewer
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.ui.detail.PostDetailActivity
import uz.socialmvp.app.ui.feed.PostAdapter
import uz.socialmvp.app.ui.messages.MessagesActivity
import uz.socialmvp.app.ui.rtc.CallActivity
import uz.socialmvp.app.ui.shop.CoinShopActivity
import uz.socialmvp.app.ui.shop.ShopStyleHelper
import uz.socialmvp.app.util.QrBitmapHelper
import uz.socialmvp.app.util.UploadHelper
import java.io.File

class ProfileActivity : AppCompatActivity() {

    private lateinit var binding: ActivityProfileBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var postAdapter: PostAdapter

    private var targetUserId: Int? = null
    private var targetUsername: String? = null
    private var currentBio: String = ""
    private var activeProfileTab: String = "posts"
    private var activeSavedCollection: String = ""
    private var savedCollections: List<BookmarkCollectionDto> = emptyList()
    private var smsVerifyEnabled: Boolean = false
    private var loadedUser: User? = null
    private var loadedStats: ProfileStats? = null
    private var posts = mutableListOf<Post>()
    private var pendingAvatarFile: File? = null
    private var pendingAvatarMime: String? = null
    private var pendingCoverFile: File? = null
    private var pendingCoverMime: String? = null
    private var reloadOnNextResume: Boolean = false

    private val avatarPicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null) {
                prepareAvatarFile(uri)
            }
        }

    private val coverPicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null) {
                prepareCoverFile(uri)
            }
        }

    override fun onResume() {
        super.onResume()
        GlobalAudioManager.attachMiniBar(this, bottomMarginDp = 16)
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
            onVoteNoteClick = { noteId, isHelpful -> voteNote(noteId, isHelpful) },
            onPlayAudioClick = { post ->
                val rel = post.audioPath
                if (!rel.isNullOrBlank()) {
                    GlobalAudioManager.play(this, RetrofitClient.resolveUrl(rel, tokenManager), "🎙 @${post.username} ovozli posti")
                }
            }
        )

        binding.recyclerProfilePosts.layoutManager = LinearLayoutManager(this)
        binding.recyclerProfilePosts.adapter = postAdapter

        binding.tabProfilePosts.setOnClickListener { selectProfileTab("posts") }
        binding.tabProfileMedia.setOnClickListener { selectProfileTab("media") }
        binding.tabProfileSaved.setOnClickListener { selectProfileTab("saved") }
        binding.tabProfileArchived.setOnClickListener { selectProfileTab("archived") }
        binding.tvSavedCollectionFilter.setOnClickListener { showSavedCollectionPicker() }

        updateTabPills()
        loadProfile()
    }

    private fun selectProfileTab(tab: String) {
        if (activeProfileTab == tab) return
        activeProfileTab = tab
        if (tab != "saved") activeSavedCollection = ""
        updateTabPills()
        loadProfile()
    }

    private fun updateTabPills() {
        val white = 0xFFFFFFFF.toInt()
        val normal = ContextCompat.getColor(this, R.color.text_primary)
        listOf(
            binding.tabProfilePosts to "posts",
            binding.tabProfileMedia to "media",
            binding.tabProfileSaved to "saved",
            binding.tabProfileArchived to "archived"
        ).forEach { (tv, code) ->
            val on = activeProfileTab == code
            tv.setBackgroundResource(if (on) R.drawable.bg_pill_blue else R.drawable.bg_chip_soft)
            tv.setTextColor(if (on) white else normal)
        }
    }

    private fun loadProfile() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                smsVerifyEnabled = api.getAuthConfig().smsRequiredOnRegister
            }
            try {
                val res = api.getProfile(
                    userId = targetUserId,
                    username = targetUsername,
                    tab = activeProfileTab,
                    collection = if (activeProfileTab == "saved" && activeSavedCollection.isNotBlank()) activeSavedCollection else null,
                    limit = 20,
                    offset = 0
                )
                val user = res.user
                val stats = res.stats
                loadedUser = user
                loadedStats = stats
                savedCollections = res.bookmarkCollections
                binding.tvSavedCollectionFilter.visibility = if (stats.isSelf && activeProfileTab == "saved") View.VISIBLE else View.GONE
                binding.tvSavedCollectionFilter.text = if (activeSavedCollection.isBlank()) {
                    "📁 To'plam: Barchasi ▾"
                } else {
                    "📁 To'plam: $activeSavedCollection ▾"
                }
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
                binding.llStatFollowers.setOnClickListener { showFollowListDialog(user.id, "followers", "@${user.username} obunachilari") }
                binding.llStatFollowing.setOnClickListener { showFollowListDialog(user.id, "following", "@${user.username} obunalari") }

                if (!user.coverPath.isNullOrBlank()) {
                    val coverUrl = RetrofitClient.resolveUrl(user.coverPath, tokenManager)
                    binding.ivProfileCover.visibility = View.VISIBLE
                    binding.ivProfileCover.load(coverUrl) { crossfade(true) }
                    binding.ivProfileCover.setOnClickListener {
                        if (stats.isSelf) showEditProfileDialog() else showFullscreenImageViewer(coverUrl, "@${user.username}")
                    }
                } else {
                    binding.ivProfileCover.visibility = View.GONE
                    binding.profileCoverWrap.setOnClickListener {
                        if (stats.isSelf) showEditProfileDialog()
                    }
                }
                binding.tvEditCoverHint.visibility = if (stats.isSelf) View.VISIBLE else View.GONE

                if (!user.avatarPath.isNullOrBlank()) {
                    val avUrl = RetrofitClient.resolveUrl(user.avatarPath, tokenManager)
                    binding.ivProfileAvatar.load(avUrl) {
                        transformations(CircleCropTransformation())
                        placeholder(R.drawable.ic_avatar_default)
                        error(R.drawable.ic_avatar_default)
                    }
                    binding.ivProfileAvatar.setOnClickListener {
                        showFullscreenImageViewer(avUrl, "@${user.username}")
                    }
                } else {
                    binding.ivProfileAvatar.setImageResource(R.drawable.ic_avatar_default)
                    binding.ivProfileAvatar.setOnClickListener(null)
                }
                ShopStyleHelper.applyAvatarFrame(binding.ivProfileAvatar, user.equippedFrame, borderDp = 3)

                binding.tabProfileSaved.visibility = if (stats.isSelf) View.VISIBLE else View.GONE
                binding.tabProfileArchived.visibility = if (stats.isSelf) View.VISIBLE else View.GONE

                if (stats.isSelf) {
                    tokenManager.setEquippedFrame(user.equippedFrame)
                    tokenManager.setEquippedBadge(user.equippedBadge)
                    tokenManager.saveRole(user.role)
                    binding.otherActionsRow.visibility = View.GONE
                    binding.selfActionsRow.visibility = View.VISIBLE
                    binding.btnProfileWalletChip.visibility = View.VISIBLE
                    binding.btnProfileWalletChip.text = "💳 ${user.walletBalanceUzs} so'm"
                    binding.btnProfileWalletChip.setOnClickListener { showWalletDialog() }
                    binding.btnProfileMenu.visibility = View.VISIBLE
                    binding.btnProfileMenu.setOnClickListener { showSelfToolsSheet(user, stats) }
                    binding.btnEditProfile.setOnClickListener { showEditProfileDialog() }
                    binding.btnAnalytics.setOnClickListener { showAnalyticsDialog() }
                    binding.btnProfileMoreSelf.setOnClickListener { showSelfToolsSheet(user, stats) }
                } else {
                    binding.selfActionsRow.visibility = View.GONE
                    binding.btnProfileWalletChip.visibility = View.GONE
                    binding.btnProfileMenu.visibility = View.GONE
                    binding.otherActionsRow.visibility = View.VISIBLE
                    binding.btnFollow.text = when {
                        stats.isFollowing -> "Obunadasiz"
                        stats.hasPendingRequest -> "So'rov yuborildi"
                        else -> "Obuna bo'lish"
                    }
                    binding.btnFollow.setOnClickListener { toggleFollow(user.id) }
                    binding.btnMessageUser.setOnClickListener {
                        startActivity(
                            Intent(this@ProfileActivity, MessagesActivity::class.java)
                                .putExtra(MessagesActivity.EXTRA_USER_ID, user.id)
                        )
                    }
                    binding.btnAskAma.setOnClickListener { showAskAmaDialog(user.id, user.username) }
                    binding.btnOtherMore.setOnClickListener { showOtherUserMoreSheet(user, stats) }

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

    private fun showSelfToolsSheet(user: User, stats: ProfileStats) {
        val actions = mutableListOf(
            SheetAction("💳", "Hamyon va To'lovlar", "Balans: ${user.walletBalanceUzs} so'm • ${user.coinsBalance} 🪙") {
                showWalletDialog()
            },
            SheetAction("🪙", "Tanga do'koni", "Ramkalar, belgilar va tangalar") {
                reloadOnNextResume = true
                startActivity(Intent(this, CoinShopActivity::class.java))
            },
            SheetAction("💸", "Pul yechish (Payout)", "Kartaga mablag' yechish so'rovi") {
                showPayoutDialog()
            },
            SheetAction(
                "👑",
                if (user.vipMonthlyUzs > 0) "VIP narxi: ${user.vipMonthlyUzs} so'm / oy" else "VIP Fan Club narxi",
                "Obunachilar uchun yopiq kontent narxi"
            ) {
                showVipPriceDialog(user.vipMonthlyUzs)
            },
            SheetAction(
                "🎭",
                if (stats.unansweredAmasCount > 0) "AMA Savollar (${stats.unansweredAmasCount})" else "AMA Quti",
                "Anonim savollarga javob berish"
            ) {
                showAmaInboxDialog(user.id)
            },
            SheetAction(
                "🔔",
                if (stats.pendingRequestsCount > 0) "Obuna so'rovlari (${stats.pendingRequestsCount})" else "Obuna so'rovlari"
            ) {
                showFollowRequestsDialog()
            },
            SheetAction(
                if (user.isPrivate) "🔒" else "🌐",
                if (user.isPrivate) "Profil: Yopiq (Private)" else "Profil: Ochiq (Public)",
                "Maxfiylik rejimini almashtirish"
            ) {
                togglePrivate()
            },
            SheetAction(
                "🛡",
                if (user.twoFactorEnabled) "2FA Himoya: Yoqiq" else "2FA Himoya: O'chiq",
                "Kirishda qo'shimcha tasdiqlash kodi"
            ) {
                toggleTwoFactor()
            },
            SheetAction("📱", "Faol seanslar & Arxiv (JSON)", "Qurilmalarni boshqarish va ma'lumot yuklash") {
                showSessionsDialog()
            }
        )
        if (!user.email.isNullOrBlank() && !user.emailVerified) {
            actions.add(SheetAction("✉", "Emailni tasdiqlash", user.email) { startEmailVerification() })
        }
        if (smsVerifyEnabled && !user.phoneVerified) {
            actions.add(SheetAction("📲", "Telefon raqamni tasdiqlash", "SMS kod orqali") { startPhoneVerification(user.phone) })
        }
        if (!user.emailVerified && user.verificationStatus != "verified") {
            val vSub = when (user.verificationStatus) {
                "pending" -> "Arizangiz ko'rib chiqilmoqda"
                "rejected" -> "Rad etilgan — qayta yuborish"
                else -> "Profilingizga tasdiq belgisini olish"
            }
            actions.add(SheetAction("✓", "Ko'k belgi so'rash", vSub) {
                if (user.verificationStatus == "pending") {
                    Toast.makeText(this, "Arizangiz moderatorlar tomonidan ko'rib chiqilmoqda", Toast.LENGTH_SHORT).show()
                } else {
                    showVerificationRequestDialog()
                }
            })
        }
        if (user.role == "admin") {
            actions.add(SheetAction("🛡", "Admin Panel", "Tizim va foydalanuvchilar boshqaruvi") {
                startActivity(Intent(this, AdminActivity::class.java))
            })
        }
        showModernBottomSheet("@${user.username} • Vositalar", "Sozlamalar va yaratuvchi imkoniyatlari", actions)
    }

    private fun showOtherUserMoreSheet(user: User, stats: ProfileStats) {
        val actions = mutableListOf(
            SheetAction("📞", "Audio qo'ng'iroq") {
                startActivity(
                    Intent(this, CallActivity::class.java)
                        .putExtra(CallActivity.EXTRA_ROLE, "caller")
                        .putExtra(CallActivity.EXTRA_CALL_TYPE, "audio")
                        .putExtra(CallActivity.EXTRA_USER_ID, user.id)
                        .putExtra(CallActivity.EXTRA_PEER_NAME, user.username)
                )
            },
            SheetAction("📹", "Video qo'ng'iroq") {
                startActivity(
                    Intent(this, CallActivity::class.java)
                        .putExtra(CallActivity.EXTRA_ROLE, "caller")
                        .putExtra(CallActivity.EXTRA_CALL_TYPE, "video")
                        .putExtra(CallActivity.EXTRA_USER_ID, user.id)
                        .putExtra(CallActivity.EXTRA_PEER_NAME, user.username)
                )
            },
            SheetAction("📲", "QR kodni ko'rish") { showQrDialog(user.username) },
            SheetAction("🚫", if (stats.isBlocked) "Blokdan chiqarish" else "Bloklash", isDestructive = true) {
                toggleBlock(user.id)
            },
            SheetAction("⚑", "Shikoyat qilish", isDestructive = true) {
                reportUser(user.id)
            }
        )
        showModernBottomSheet("@${user.username}", null, actions)
    }

    private fun showFollowListDialog(userId: Int, type: String, title: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getFollowList(userId = userId, type = type)
                if (res.users.isEmpty()) {
                    Toast.makeText(this@ProfileActivity, "Ro'yxat bo'sh", Toast.LENGTH_SHORT).show()
                    return@launch
                }
                showModernBottomSheet(
                    title = title,
                    subtitle = "${res.users.size} ta foydalanuvchi",
                    actions = res.users.map { u ->
                        SheetAction("👤", "@${u.username}", u.bio?.take(48)) {
                            startActivity(
                                Intent(this@ProfileActivity, ProfileActivity::class.java)
                                    .putExtra(EXTRA_USER_ID, u.id)
                            )
                        }
                    }
                )
            }.onFailure {
                Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun toggleTwoFactor() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.toggle2fa()
                loadedUser = loadedUser?.copy(twoFactorEnabled = res.twoFactorEnabled)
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

    private fun showAnalyticsDialog(days: Int = 7) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val a = api.getAnalytics(days = days).analytics
                val dp = resources.displayMetrics.density
                fun dpx(v: Int) = (v * dp).toInt()

                val root = LinearLayout(this@ProfileActivity).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(dpx(18), dpx(14), dpx(18), dpx(10))
                }

                var dlg: AlertDialog? = null
                val tabsRow = LinearLayout(this@ProfileActivity).apply {
                    orientation = LinearLayout.HORIZONTAL
                    setPadding(0, 0, 0, dpx(10))
                }
                listOf(7 to "7 kun", 30 to "30 kun").forEach { (dVal, label) ->
                    tabsRow.addView(Button(this@ProfileActivity).apply {
                        text = label
                        isAllCaps = false
                        layoutParams = LinearLayout.LayoutParams(0, dpx(36), 1f).apply {
                            if (dVal == 7) marginEnd = dpx(6)
                        }
                        setOnClickListener {
                            if (days != dVal) {
                                dlg?.dismiss()
                                showAnalyticsDialog(dVal)
                            }
                        }
                    })
                }
                root.addView(tabsRow)

                val rev = a.revenue
                val revText = if (rev != null) {
                    """
                    💰 Daromad ($days kun / Jami)
                    Jami tushum: ${rev.totalUzs} so'm
                    • Donatlar: ${rev.donationsUzs} so'm
                    • Pullik postlar: ${rev.paidPostsUzs} so'm
                    • Milo Market: ${rev.marketUzs} so'm
                    • Tadbirlar: ${rev.eventsUzs} so'm
                    • Faol VIP obunachilar: ${rev.vipCount} ta
                    """.trimIndent()
                } else {
                    "💰 Daromad ma'lumotlari mavjud emas"
                }

                root.addView(TextView(this@ProfileActivity).apply {
                    text = """
                        📊 Creator Studio ($days kunlik)
                        Daraja: ${a.karmaLevel.ifBlank { "Boshlovchi" }} (✨ ${a.karmaPoints} karma • 🔥 ${a.streakDays} kun streak)
                        Postlar: ${a.publishedCount} nashr • ${a.draftsCount} qoralama • ${a.scheduledCount} rejali
                        Qamrov: 👁 ${a.totalViews} • ❤ ${a.totalLikes} • 💬 ${a.totalComments} • 🔁 ${a.totalReposts}
                        Obunachilar: ${a.followersCount} • AMA javoblar: ${a.amaAnsweredCount}

                        $revText
                    """.trimIndent()
                    textSize = 13.5f
                    setPadding(0, 0, 0, dpx(10))
                })

                val series = a.dailySeries.takeLast(7)
                if (series.isNotEmpty()) {
                    root.addView(TextView(this@ProfileActivity).apply {
                        text = "📈 Oxirgi kunlar faolligi:"
                        textSize = 13.5f
                        setTypeface(typeface, android.graphics.Typeface.BOLD)
                    })
                    val maxViews = (series.maxOfOrNull { it.views + it.likes * 3 + it.posts * 5 } ?: 1).coerceAtLeast(1)
                    series.forEach { pt ->
                        val score = pt.views + pt.likes * 3 + pt.posts * 5
                        val pct = ((score * 100) / maxViews).coerceIn(if (score > 0) 6 else 0, 100)
                        root.addView(TextView(this@ProfileActivity).apply {
                            text = "${pt.label}: 👁 ${pt.views}  ❤ ${pt.likes}  📝 ${pt.posts}"
                            textSize = 12f
                            setPadding(0, dpx(4), 0, dpx(1))
                        })
                        root.addView(ProgressBar(this@ProfileActivity, null, android.R.attr.progressBarStyleHorizontal).apply {
                            max = 100
                            progress = pct
                        })
                    }
                }

                if (a.topSupporters.isNotEmpty()) {
                    val supLines = a.topSupporters.joinToString("\n") { "• @${it.username} — ${it.totalUzs} so'm" }
                    root.addView(TextView(this@ProfileActivity).apply {
                        text = "\n👑 Top homiylar:\n$supLines"
                        textSize = 13f
                    })
                }

                val topLines = if (a.topPosts.isEmpty()) {
                    "Hozircha postlar yo'q."
                } else {
                    a.topPosts.joinToString("\n") { "• \"${it.preview}\" — 👁 ${it.viewsCount}, ❤ ${it.likesCount}" }
                }
                root.addView(TextView(this@ProfileActivity).apply {
                    text = "\n🔥 Eng ko'p ko'rilgan postlar:\n$topLines"
                    textSize = 13f
                })

                val scroll = ScrollView(this@ProfileActivity).apply { addView(root) }
                dlg = AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("📊 Creator Studio ($days kun)")
                    .setView(scroll)
                    .setPositiveButton("Yopish", null)
                    .create()
                dlg.show()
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
                    .setTitle("📱 Faol seanslar va Arxiv")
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
                    .setPositiveButton("📦 Arxiv (JSON)") { _, _ ->
                        exportAndShareArchive()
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

    private fun exportAndShareArchive() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.exportUserData()
                val archive = res.export ?: error("Arxiv bo'sh")
                val json = GsonBuilder().setPrettyPrinting().create().toJson(archive)
                val outFile = File(cacheDir, "milo_archive_${System.currentTimeMillis()}.json")
                outFile.writeText(json, Charsets.UTF_8)
                val uri = FileProvider.getUriForFile(this@ProfileActivity, "${packageName}.fileprovider", outFile)
                Toast.makeText(
                    this@ProfileActivity,
                    "📦 Tayyor: ${archive.posts.size} post, ${archive.comments.size} izoh, ${archive.bookmarks.size} saqlangan",
                    Toast.LENGTH_LONG
                ).show()
                val share = Intent(Intent.ACTION_SEND).apply {
                    type = "application/json"
                    putExtra(Intent.EXTRA_STREAM, uri)
                    putExtra(Intent.EXTRA_SUBJECT, "Milo hisob arxivi")
                    addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                }
                startActivity(Intent.createChooser(share, "Milo arxivini saqlash yoki yuborish"))
            }.onFailure {
                Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(it), Toast.LENGTH_LONG).show()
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
        pendingAvatarFile = null
        pendingAvatarMime = null
        pendingCoverFile = null
        pendingCoverMime = null
        val container = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val etBio = EditText(this).apply {
            hint = "Bio (max 300 belgi)"
            setText(currentBio)
        }
        val btnPickAvatar = android.widget.Button(this).apply {
            text = "🖼 Avatar tanlash"
            setOnClickListener { avatarPicker.launch("image/*") }
        }
        val btnPickCover = android.widget.Button(this).apply {
            text = "🌄 Muqova (Cover) tanlash"
            setOnClickListener { coverPicker.launch("image/*") }
        }
        container.addView(etBio)
        container.addView(btnPickAvatar)
        container.addView(btnPickCover)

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
        val copied = UploadHelper.copyUriToCacheFile(this, uri, "avatar", 3L * 1024L * 1024L)
        if (copied == null || copied.second !in listOf("image/jpeg", "image/png", "image/webp", "image/gif")) {
            copied?.first?.delete()
            Toast.makeText(this, "Faqat JPG, PNG, WEBP yoki GIF (max 3 MB) tanlang", Toast.LENGTH_SHORT).show()
            return
        }
        pendingAvatarFile = copied.first
        pendingAvatarMime = copied.second
        Toast.makeText(this, "Avatar tanlandi, Saqlash tugmasini bosing", Toast.LENGTH_SHORT).show()
    }

    private fun prepareCoverFile(uri: Uri) {
        val copied = UploadHelper.copyUriToCacheFile(this, uri, "cover", 3L * 1024L * 1024L)
        if (copied == null || copied.second !in listOf("image/jpeg", "image/png", "image/webp", "image/gif")) {
            copied?.first?.delete()
            Toast.makeText(this, "Faqat JPG, PNG, WEBP yoki GIF (max 3 MB) tanlang", Toast.LENGTH_SHORT).show()
            return
        }
        pendingCoverFile = copied.first
        pendingCoverMime = copied.second
        Toast.makeText(this, "Muqova tanlandi, Saqlash tugmasini bosing", Toast.LENGTH_SHORT).show()
    }

    private fun saveProfile(bio: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val bioBody = bio.toRequestBody("text/plain".toMediaType())
                val removeBody = "0".toRequestBody("text/plain".toMediaType())
                val avatarPart = pendingAvatarFile?.let { file ->
                    UploadHelper.filePart("avatar", file, pendingAvatarMime ?: "image/jpeg")
                }
                val coverPart = pendingCoverFile?.let { file ->
                    UploadHelper.filePart("cover", file, pendingCoverMime ?: "image/jpeg")
                }
                api.updateProfile(bio = bioBody, removeAvatar = removeBody, avatar = avatarPart, removeCover = removeBody, cover = coverPart)
                pendingAvatarFile?.delete()
                pendingCoverFile?.delete()
                pendingAvatarFile = null
                pendingAvatarMime = null
                pendingCoverFile = null
                pendingCoverMime = null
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
                if (res.bookmarked && activeProfileTab != "saved") {
                    val etCol = EditText(this@ProfileActivity).apply {
                        hint = "To'plam (ixtiyoriy: IT, Retsept, Dizayn)"
                    }
                    AlertDialog.Builder(this@ProfileActivity)
                        .setTitle("📁 To'plamga saralash (ixtiyoriy)")
                        .setView(etCol)
                        .setPositiveButton("Saqlash") { _, _ ->
                            val col = etCol.text?.toString()?.trim().orEmpty()
                            if (col.isNotEmpty()) {
                                lifecycleScope.launch {
                                    runCatching {
                                        api.toggleBookmark(BookmarkRequest(postId, action = "set_collection", collectionName = col))
                                    }.onSuccess { r ->
                                        Toast.makeText(this@ProfileActivity, r.message ?: "To'plamga saqlandi", Toast.LENGTH_SHORT).show()
                                    }
                                }
                            }
                        }
                        .setNegativeButton("Umumiy", null)
                        .show()
                }
            } catch (_: Exception) {
            }
        }
    }

    private fun showSavedCollectionPicker() {
        val labels = mutableListOf("Barchasi (barcha saqlanganlar)")
        val values = mutableListOf("")
        savedCollections.forEach { c ->
            labels.add("📁 ${c.name} (${c.count})")
            values.add(c.name)
        }
        AlertDialog.Builder(this)
            .setTitle("📁 Saqlangan to'plamlar")
            .setItems(labels.toTypedArray()) { _, idx ->
                activeSavedCollection = values[idx]
                loadProfile()
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showVerificationRequestDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 16, 40, 8)
        }
        val etFullName = EditText(this).apply { hint = "To'liq ism yoki loyiha nomi" }
        val etCategory = EditText(this).apply { hint = "Yo'nalish (Creator, IT, Biznes...)"; setText("Creator") }
        val etLink = EditText(this).apply { hint = "Havola (https://..., ixtiyoriy)" }
        val etReason = EditText(this).apply { hint = "Nima uchun tasdiqlanishi kerak? (kamida 10 belgi)" }
        box.addView(etFullName)
        box.addView(etCategory)
        box.addView(etLink)
        box.addView(etReason)

        AlertDialog.Builder(this)
            .setTitle("✓ Ko'k belgi (Verifikatsiya) arizasi")
            .setView(box)
            .setPositiveButton("Yuborish") { _, _ ->
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        api.submitVerificationRequest(
                            request = VerificationRequestBody(
                                fullName = etFullName.text?.toString()?.trim().orEmpty(),
                                category = etCategory.text?.toString()?.trim().orEmpty().ifBlank { "Creator" },
                                socialLink = etLink.text?.toString()?.trim()?.takeIf { it.isNotEmpty() },
                                reason = etReason.text?.toString()?.trim().orEmpty()
                            )
                        )
                    }.onSuccess { r ->
                        Toast.makeText(this@ProfileActivity, r.message ?: "Yuborildi!", Toast.LENGTH_SHORT).show()
                        loadProfile()
                    }.onFailure { err ->
                        Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(err), Toast.LENGTH_LONG).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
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
                val btnP2pTransfer = android.widget.Button(this@ProfileActivity, null, android.R.attr.borderlessButtonStyle).apply {
                    text = "💸 Do'stga pul / tanga o'tkazish (P2P) →"
                    isAllCaps = false
                    setTextColor(androidx.core.content.ContextCompat.getColor(this@ProfileActivity, uz.socialmvp.app.R.color.brand_primary))
                    setBackgroundResource(uz.socialmvp.app.R.drawable.bg_chip_soft)
                }
                wrap.addView(etAmt)
                wrap.addView(etPromo)
                wrap.addView(btnP2pTransfer)
                wrap.addView(btnShopLink)
                wrap.addView(btnPayoutLink)
                val lastTrSummary = w.transfers.take(2).joinToString("\n") { tr ->
                    val dir = if (tr.isOutgoing) "↗ @${tr.recipientUsername}" else "↙ @${tr.senderUsername}"
                    val amtTxt = if (tr.currency == "coins") "${tr.amount} 🪙" else "${tr.amount} so'm"
                    "$dir: $amtTxt"
                }
                val msgText = buildString {
                    append("Jonli sovg'alardan: ${w.giftsEarnedUzs} so'm\nSummani kiriting (Payme/Click) yoki Promo kod:")
                    if (lastTrSummary.isNotBlank()) {
                        append("\n\nSo'nggi P2P o'tkazmalar:\n$lastTrSummary")
                    }
                }
                val walletDialog = AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("💳 Hamyon: ${w.walletBalanceUzs} so'm • ${w.coinsBalance} 🪙")
                    .setMessage(msgText)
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
                btnP2pTransfer.setOnClickListener {
                    walletDialog.dismiss()
                    showP2PTransferDialog()
                }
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

    private fun showP2PTransferDialog(prefillUser: String = "") {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 16, 44, 8)
        }
        val etUser = EditText(this).apply {
            hint = "Qabul qiluvchi (@username)"
            if (prefillUser.isNotBlank()) setText(prefillUser)
        }
        val chkCoins = android.widget.CheckBox(this).apply {
            text = "🪙 Tanga o'tkazish (belgilanmasa — So'm)"
        }
        val etAmt = EditText(this).apply {
            hint = "Miqdor (so'm yoki tanga)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
            setText("5000")
        }
        val etNote = EditText(this).apply {
            hint = "Izoh (ixtiyoriy)"
        }
        chkCoins.setOnCheckedChangeListener { _, isCoins ->
            etAmt.setText(if (isCoins) "10" else "5000")
        }
        box.addView(etUser)
        box.addView(chkCoins)
        box.addView(etAmt)
        box.addView(etNote)

        AlertDialog.Builder(this)
            .setTitle("💸 P2P O'tkazma")
            .setView(box)
            .setPositiveButton("O'tkazish") { _, _ ->
                val target = etUser.text.toString().trim().removePrefix("@")
                val amt = etAmt.text.toString().trim().toLongOrNull() ?: 0L
                val cur = if (chkCoins.isChecked) "coins" else "uzs"
                val note = etNote.text.toString().trim()
                if (target.isBlank() || amt <= 0L) {
                    Toast.makeText(this, "Foydalanuvchi va miqdorni kiriting", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        api.walletTransfer(request = WalletTransferRequest(target, cur, amt, note))
                    }.onSuccess { r ->
                        Toast.makeText(this@ProfileActivity, r.message ?: "O'tkazildi!", Toast.LENGTH_SHORT).show()
                        loadProfile()
                    }.onFailure { err ->
                        Toast.makeText(this@ProfileActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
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
