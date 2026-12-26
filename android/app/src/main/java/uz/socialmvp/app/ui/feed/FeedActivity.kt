package uz.socialmvp.app.ui.feed

import android.Manifest
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.res.ColorStateList
import android.graphics.Color
import android.media.AudioAttributes
import android.media.MediaPlayer
import android.media.Ringtone
import android.media.RingtoneManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.view.inputmethod.EditorInfo
import android.view.inputmethod.InputMethodManager
import android.widget.Button
import android.widget.CheckBox
import android.widget.EditText
import android.widget.HorizontalScrollView
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import coil.load
import coil.transform.CircleCropTransformation
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.app.AppCompatDelegate
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.google.android.material.appbar.AppBarLayout
import com.google.firebase.messaging.FirebaseMessaging
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import uz.socialmvp.app.MiloApplication
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.CallStatusRequest
import uz.socialmvp.app.data.model.ConfirmSandboxRequest
import uz.socialmvp.app.data.model.CreateOrderRequest
import uz.socialmvp.app.data.model.DonateGiftItem
import uz.socialmvp.app.data.model.DonatePostRequest
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.model.PostIdPayRequest
import uz.socialmvp.app.data.model.StoryGroupDto
import uz.socialmvp.app.data.model.StoryReactRequest
import uz.socialmvp.app.data.model.StoryReplyRequest
import uz.socialmvp.app.data.model.UserSearchItem
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityFeedBinding
import uz.socialmvp.app.databinding.ItemStoryBinding
import uz.socialmvp.app.ui.admin.AdminActivity
import uz.socialmvp.app.ui.auth.LockScreenActivity
import uz.socialmvp.app.ui.auth.LoginActivity
import uz.socialmvp.app.ui.clubs.ClubsActivity
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.showGiftCelebration
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.ui.common.showStoryViewerDialog
import uz.socialmvp.app.ui.detail.PostDetailActivity
import uz.socialmvp.app.ui.groups.GroupsActivity
import uz.socialmvp.app.ui.leaderboard.LeaderboardActivity
import uz.socialmvp.app.ui.messages.MessagesActivity
import uz.socialmvp.app.ui.notifications.NotificationsActivity
import uz.socialmvp.app.ui.profile.ProfileActivity
import uz.socialmvp.app.ui.reels.ReelsActivity
import uz.socialmvp.app.ui.rtc.CallActivity
import uz.socialmvp.app.ui.rtc.LiveStreamActivity
import uz.socialmvp.app.ui.shop.CoinShopActivity
import uz.socialmvp.app.ui.shop.ShopStyleHelper
import uz.socialmvp.app.ui.spaces.SpacesActivity
import uz.socialmvp.app.ui.watch.WatchPartyActivity
import uz.socialmvp.app.util.QrBitmapHelper
import uz.socialmvp.app.util.Strings
import uz.socialmvp.app.util.UploadHelper
import java.io.File

class FeedActivity : AppCompatActivity() {

    private lateinit var binding: ActivityFeedBinding
    private val viewModel: FeedViewModel by viewModels()

    private lateinit var postAdapter: PostAdapter
    private val selectedImages = mutableListOf<Pair<File, String>>()
    private var selectedVideoFile: File? = null
    private var selectedVideoMime: String? = null
    private var selectedAudioFile: File? = null
    private var selectedAudioMime: String? = null
    private var pendingPollQuestion: String? = null
    private var pendingPollOptions: List<String> = emptyList()
    private val pendingThreadParts = mutableListOf<String>()
    private var pendingDebateTopic: String? = null
    private var pendingDebateSideA: String? = null
    private var pendingDebateSideB: String? = null
    private var pendingUnlockQ: String? = null
    private var pendingUnlockA: String? = null
    private var pendingUnlockS: String? = null
    private var pendingPriceUzs: Long = 0L
    private var pendingTeaserText: String? = null
    private var pendingGoalTitle: String? = null
    private var pendingGoalTargetUzs: Long = 0L
    private var pendingExpiresMin: Int? = null
    private var pendingMaxViews: Int? = null
    private var pendingStatus: String = "published"
    private var pendingScheduleAt: String? = null
    private var feedMediaPlayer: MediaPlayer? = null
    private var incomingCallDialog: AlertDialog? = null
    private var activeIncomingCallId: Int = 0
    private var incomingRingtone: Ringtone? = null
    private var pendingStoryImageFile: File? = null
    private var pendingStoryImageMime: String? = null
    private var pendingStoryImageLabel: TextView? = null
    private var refreshShopOnResume: Boolean = false
    private var pendingRemixPost: Post? = null
    private var pendingRemixMode: String = "duet"

    private val feedRemixVideoPicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            val src = pendingRemixPost ?: return@registerForActivityResult
            pendingRemixPost = null
            if (uri != null) promptAndUploadFeedRemix(src, pendingRemixMode, uri)
        }

    private val lockSetupLauncher =
        registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { _ -> }

    private val storyImagePicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null) {
                val mime = contentResolver.getType(uri) ?: "image/jpeg"
                val ext = when (mime) {
                    "image/gif" -> "gif"
                    "image/png" -> "png"
                    "image/webp" -> "webp"
                    else -> "jpg"
                }
                val temp = File(cacheDir, "story_${System.currentTimeMillis()}.$ext")
                contentResolver.openInputStream(uri)?.use { input ->
                    temp.outputStream().use { out -> input.copyTo(out) }
                }
                if (temp.length() in 1..(4 * 1024 * 1024)) {
                    pendingStoryImageFile = temp
                    pendingStoryImageMime = mime
                    pendingStoryImageLabel?.text = "📷 Rasm tanlandi (${temp.length() / 1024} KB)"
                    pendingStoryImageLabel?.visibility = View.VISIBLE
                } else {
                    temp.delete()
                    Toast.makeText(this, "Rasm 4 MB dan kichik bo'lishi kerak", Toast.LENGTH_SHORT).show()
                }
            }
        }

    private val imagePicker =
        registerForActivityResult(ActivityResultContracts.GetMultipleContents()) { uris: List<Uri> ->
            if (uris.isNotEmpty()) {
                prepareSelectedImages(uris.take(4))
            }
        }

    private val videoPicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null) {
                prepareSelectedVideo(uri)
            }
        }

    private val audioPostPicker =
        registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
            if (uri != null) {
                prepareSelectedAudio(uri)
            }
        }

    private val notifPermissionLauncher =
        registerForActivityResult(ActivityResultContracts.RequestPermission()) { _ -> }

    override fun onCreate(savedInstanceState: Bundle?) {
        AppCompatDelegate.setDefaultNightMode(
            if (TokenManager(this).isDarkMode()) AppCompatDelegate.MODE_NIGHT_YES
            else AppCompatDelegate.MODE_NIGHT_NO
        )
        super.onCreate(savedInstanceState)

        if (!viewModel.tokenManager.isLoggedIn()) {
            redirectToLogin()
            return
        }

        binding = ActivityFeedBinding.inflate(layoutInflater)
        setContentView(binding.root)

        setupRecyclerView()
        setupClickListeners()
        applyLanguage()
        observeState()
        setupNotificationsAndFcm()
        startIncomingCallPolling()
    }

    override fun onResume() {
        super.onResume()
        if (refreshShopOnResume) {
            refreshShopOnResume = false
            ShopStyleHelper.applyAvatarFrame(binding.ivTopAvatar, viewModel.tokenManager.getEquippedFrame(), borderDp = 2)
            viewModel.loadFeed(refresh = true)
        }
        viewModel.refreshBadges()
        checkIncomingCalls()
    }

    override fun onPause() {
        postAdapter.releasePlayer()
        stopIncomingRingtone()
        super.onPause()
    }

    private fun setupRecyclerView() {
        postAdapter = PostAdapter(
            onLikeClick = { post -> viewModel.toggleLike(post.id) },
            onCommentClick = { post ->
                startActivity(
                    Intent(this, PostDetailActivity::class.java)
                        .putExtra(PostDetailActivity.EXTRA_POST_ID, post.id)
                )
            },
            onAuthorClick = { post ->
                startActivity(
                    Intent(this, ProfileActivity::class.java)
                        .putExtra(ProfileActivity.EXTRA_USER_ID, post.userId)
                )
            },
            onRepostClick = { post -> showRepostDialog(post) },
            onBookmarkClick = { post -> viewModel.toggleBookmark(post.id) },
            onHashtagClick = { tag -> viewModel.setTagFilter(tag) },
            onMentionClick = { username ->
                startActivity(
                    Intent(this, ProfileActivity::class.java)
                        .putExtra(ProfileActivity.EXTRA_USERNAME, username)
                )
            },
            onEditClick = { post -> showEditPostDialog(post) },
            onDeleteClick = { post -> confirmDeletePost(post) },
            onReportClick = { post -> showReportDialog("post", post.id) },
            onReactionClick = { post, reaction -> viewModel.toggleLike(post.id, reaction) },
            onVotePollClick = { optionId -> viewModel.votePoll(optionId) },
            onVideoClick = { post ->
                if (!post.videoPath.isNullOrBlank()) {
                    startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(RetrofitClient.resolveUrl(post.videoPath, viewModel.tokenManager))))
                }
            },
            onPinClick = { post -> viewModel.pinPost(post.id) },
            onPublishDraftClick = { post -> viewModel.publishDraft(post.id) },
            onAddNoteClick = { post -> showAddNoteDialog(post) },
            onVoteNoteClick = { noteId, helpful -> viewModel.voteContextNote(noteId, helpful) },
            onPlayAudioClick = { post -> playPostAudio(post.audioPath) },
            onUnlockClick = { post -> showUnlockDialog(post) },
            onDebateVoteClick = { post, side -> showDebateVoteDialog(post, side) },
            onShareCardClick = { post -> showShareCardDialog(post) },
            onTranslateClick = { post ->
                val curLang = viewModel.tokenManager.getLanguage()
                val target = if (curLang == "uz") "en" else curLang
                viewModel.translatePost(post.content, target) { translated ->
                    AlertDialog.Builder(this@FeedActivity)
                        .setTitle("🌐 Tarjima")
                        .setMessage(translated)
                        .setPositiveButton("Yopish", null)
                        .show()
                }
            },
            onSummarizeClick = { post ->
                viewModel.summarizePost(post.id) { summary ->
                    AlertDialog.Builder(this@FeedActivity)
                        .setTitle("✨ TL;DR Qisqa xulosa")
                        .setMessage(summary)
                        .setPositiveButton("Yopish", null)
                        .show()
                }
            },
            onClubClick = { _ -> startActivity(Intent(this, ClubsActivity::class.java)) },
            onDonateClick = { post -> showDonatePostDialog(post) },
            onPaidUnlockClick = { post -> showUnlockPaidPostDialog(post) },
            onRemixClick = { post -> showFeedRemixSheet(post) }
        )

        val layoutManager = LinearLayoutManager(this)
        binding.recyclerFeed.apply {
            this.layoutManager = layoutManager
            adapter = postAdapter
            addOnScrollListener(object : RecyclerView.OnScrollListener() {
                override fun onScrolled(rv: RecyclerView, dx: Int, dy: Int) {
                    if (dy > 0) {
                        val lastVisible = layoutManager.findLastVisibleItemPosition()
                        if (lastVisible >= postAdapter.itemCount - 4) {
                            viewModel.loadFeed(refresh = false)
                        }
                    }
                }
            })
        }

        binding.appBarFeed.addOnOffsetChangedListener(AppBarLayout.OnOffsetChangedListener { _, verticalOffset ->
            binding.swipeRefresh.isEnabled = (verticalOffset == 0)
        })

        binding.swipeRefresh.setOnRefreshListener {
            viewModel.loadFeed(refresh = true)
            viewModel.loadStories()
            viewModel.loadDiscover()
            viewModel.refreshBadges()
        }
    }

    private fun setupClickListeners() {
        binding.btnTabAll.setOnClickListener { viewModel.setFeedMode("all") }
        binding.btnTabForYou.setOnClickListener { viewModel.setFeedMode("for_you") }
        binding.btnTabFollowing.setOnClickListener { viewModel.setFeedMode("following") }
        binding.btnTabBookmarks.setOnClickListener { viewModel.setFeedMode("bookmarks") }
        binding.btnTabDrafts.setOnClickListener { viewModel.setFeedMode("drafts") }
        binding.btnClearTag.setOnClickListener { viewModel.setTagFilter(null) }

        binding.btnMoreHub.setOnClickListener { showExploreHubDialog() }
        binding.navExplore.setOnClickListener { showExploreHubDialog() }
        binding.navHome.setOnClickListener {
            viewModel.setFeedMode("all")
            binding.appBarFeed.setExpanded(true, true)
            binding.recyclerFeed.smoothScrollToPosition(0)
        }
        binding.navCreateFab.setOnClickListener {
            binding.appBarFeed.setExpanded(true, true)
            binding.recyclerFeed.smoothScrollToPosition(0)
            binding.etPostContent.requestFocus()
            val imm = getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
            imm?.showSoftInput(binding.etPostContent, InputMethodManager.SHOW_IMPLICIT)
        }

        binding.btnSearchToggle.setOnClickListener {
            val showing = binding.searchBarRow.visibility == View.VISIBLE
            binding.searchBarRow.visibility = if (showing) View.GONE else View.VISIBLE
            if (!showing) {
                binding.etSearch.requestFocus()
                val imm = getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
                imm?.showSoftInput(binding.etSearch, InputMethodManager.SHOW_IMPLICIT)
            }
        }
        binding.btnSearch.setOnClickListener {
            viewModel.search(binding.etSearch.text?.toString().orEmpty())
        }
        binding.etSearch.setOnEditorActionListener { _, actionId, _ ->
            if (actionId == EditorInfo.IME_ACTION_SEARCH) {
                viewModel.search(binding.etSearch.text?.toString().orEmpty())
                true
            } else false
        }

        binding.btnPickImage.setOnClickListener {
            (application as? MiloApplication)?.suppressNextLockOnce()
            imagePicker.launch("image/*")
        }

        binding.btnPickVideo.setOnClickListener {
            (application as? MiloApplication)?.suppressNextLockOnce()
            videoPicker.launch("video/*")
        }

        binding.btnAudioPost.setOnClickListener {
            (application as? MiloApplication)?.suppressNextLockOnce()
            audioPostPicker.launch("audio/*")
        }

        binding.btnTogglePoll.setOnClickListener {
            showPollBuilderDialog()
        }

        binding.btnComposerExtras.setOnClickListener {
            showV7ExtrasMenu()
        }

        binding.btnScheduleMode.setOnClickListener {
            showScheduleDialog()
        }

        binding.btnAddStory.setOnClickListener {
            showCreateStoryDialog()
        }

        binding.btnDiscover.setOnClickListener {
            showExploreHubDialog()
        }

        binding.btnPublish.setOnClickListener {
            val content = binding.etPostContent.text?.toString().orEmpty()
            viewModel.createPost(
                content = content,
                imageFiles = selectedImages.toList(),
                videoFile = selectedVideoFile,
                videoMime = selectedVideoMime,
                audioFile = selectedAudioFile,
                audioMime = selectedAudioMime,
                pollQuestion = pendingPollQuestion,
                pollOptions = pendingPollOptions,
                threadParts = pendingThreadParts.toList(),
                debateTopic = pendingDebateTopic,
                debateSideA = pendingDebateSideA,
                debateSideB = pendingDebateSideB,
                unlockQuestion = pendingUnlockQ,
                unlockAnswer = pendingUnlockA,
                unlockSecretText = pendingUnlockS,
                priceUzs = pendingPriceUzs,
                teaserText = pendingTeaserText,
                goalTitle = pendingGoalTitle,
                goalTargetUzs = pendingGoalTargetUzs,
                expiresInMinutes = pendingExpiresMin,
                maxViews = pendingMaxViews,
                status = pendingStatus,
                scheduledAt = pendingScheduleAt
            )
        }

        binding.btnMessages.setOnClickListener {
            startActivity(Intent(this, MessagesActivity::class.java))
        }

        binding.btnNotifications.setOnClickListener {
            startActivity(Intent(this, NotificationsActivity::class.java))
        }

        binding.btnProfile.setOnClickListener {
            startActivity(Intent(this, ProfileActivity::class.java))
        }

        binding.btnProfileMenu.setOnClickListener {
            showAccountMenuDialog()
        }

        binding.btnEmptyRetry.setOnClickListener {
            viewModel.loadFeed(refresh = true)
            viewModel.loadStories()
        }

        binding.btnSyncOffline.setOnClickListener {
            viewModel.syncOfflineQueue()
        }

        binding.tvSelectedImage.setOnClickListener {
            selectedImages.clear()
            selectedVideoFile = null
            selectedVideoMime = null
            selectedAudioFile = null
            selectedAudioMime = null
            pendingPollQuestion = null
            pendingPollOptions = emptyList()
            pendingThreadParts.clear()
            pendingDebateTopic = null
            pendingUnlockQ = null
            pendingPriceUzs = 0L
            pendingGoalTitle = null
            pendingGoalTargetUzs = 0L
            pendingExpiresMin = null
            pendingMaxViews = null
            pendingStatus = "published"
            pendingScheduleAt = null
            binding.tvSelectedImage.visibility = View.GONE
            Toast.makeText(this, "Biriktirmalar tozalandi", Toast.LENGTH_SHORT).show()
        }
    }

    private fun showLanguageDialog() {
        val langs = Strings.supportedLanguages
        val labels = langs.map { it.second }.toTypedArray()
        val cur = viewModel.tokenManager.getLanguage()
        val checkedIdx = langs.indexOfFirst { it.first == cur }.coerceAtLeast(0)
        AlertDialog.Builder(this)
            .setTitle("🌐 Tilni tanlang / Select Language")
            .setSingleChoiceItems(labels, checkedIdx) { dlg, idx ->
                val chosen = langs[idx].first
                viewModel.tokenManager.setLanguage(chosen)
                applyLanguage()
                dlg.dismiss()
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showAccountMenuDialog() {
        val state = viewModel.uiState.value
        val uname = state.myUsername.ifBlank { viewModel.tokenManager.getUsername().orEmpty() }
        val isAdmin = state.isAdmin || viewModel.tokenManager.getRole() == "admin"
        val lockActive = viewModel.tokenManager.isAppLockEnabled()
        val actions = mutableListOf(
            SheetAction("👤", "Profil", "@$uname profilini ochish") {
                startActivity(Intent(this, ProfileActivity::class.java))
            },
            SheetAction("🪙", "Tanga do'koni", "Tangaga avatar ramkasi va nishonlar") {
                refreshShopOnResume = true
                startActivity(Intent(this, CoinShopActivity::class.java))
            },
            SheetAction(
                "🔐",
                "Ilova qulfi",
                if (lockActive) "Faol • PIN va barmoq izi" else "O'chirilgan • PIN o'rnatish"
            ) {
                openAppLockSettings()
            },
            SheetAction(
                if (viewModel.tokenManager.isDarkMode()) "☀️" else "🌙",
                if (viewModel.tokenManager.isDarkMode()) "Kunduzgi mavzu" else "Tungi mavzu",
                "Ilova ko'rinishini almashtirish"
            ) {
                val nextDark = !viewModel.tokenManager.isDarkMode()
                viewModel.tokenManager.setDarkMode(nextDark)
                AppCompatDelegate.setDefaultNightMode(
                    if (nextDark) AppCompatDelegate.MODE_NIGHT_YES else AppCompatDelegate.MODE_NIGHT_NO
                )
            },
            SheetAction("🌐", "Tilni tanlash", "Joriy: ${viewModel.tokenManager.getLanguage().uppercase()}") {
                showLanguageDialog()
            }
        )
        if (isAdmin) {
            actions.add(SheetAction("🛡", "Admin Panel", "Moderatsiya va tizim boshqaruvi") {
                startActivity(Intent(this, AdminActivity::class.java))
            })
        }
        actions.add(SheetAction("🚪", "Chiqish", "Akkauntdan chiqish", isDestructive = true) {
            viewModel.logout()
        })

        showModernBottomSheet(
            title = state.appName,
            subtitle = if (uname.isNotBlank()) "@$uname" else null,
            actions = actions
        )
    }

    private fun openAppLockSettings() {
        val tm = viewModel.tokenManager
        if (!tm.isAppLockEnabled()) {
            lockSetupLauncher.launch(
                Intent(this, LockScreenActivity::class.java)
                    .putExtra(LockScreenActivity.EXTRA_MODE, LockScreenActivity.MODE_SETUP)
            )
            return
        }
        val bioEnabled = tm.isBiometricEnabled()
        showModernBottomSheet(
            title = "🔐 Ilova qulfi",
            subtitle = "4 raqamli PIN va barmoq izi himoyasi",
            actions = listOf(
                SheetAction("🔒", "Ilovani hozir qulflash", "PIN ekranini darhol ko'rsatish") {
                    (application as? MiloApplication)?.requireLockOnNextResume()
                    startActivity(Intent(this, LockScreenActivity::class.java))
                },
                SheetAction("🔁", "PIN kodni o'zgartirish", "Yangi 4 raqamli kod belgilash") {
                    lockSetupLauncher.launch(
                        Intent(this, LockScreenActivity::class.java)
                            .putExtra(LockScreenActivity.EXTRA_MODE, LockScreenActivity.MODE_SETUP)
                    )
                },
                SheetAction(
                    "👆",
                    if (bioEnabled) "Barmoq izini o'chirish" else "Barmoq izini yoqish",
                    if (bioEnabled) "Hozir yoqiq" else "Hozir o'chiq"
                ) {
                    tm.setBiometricEnabled(!bioEnabled)
                    Toast.makeText(
                        this,
                        if (!bioEnabled) "Barmoq izi qulfi yoqildi" else "Barmoq izi qulfi o'chirildi",
                        Toast.LENGTH_SHORT
                    ).show()
                },
                SheetAction("🔓", "Ilova qulfini o'chirish", "PIN himoyasini bekor qilish", isDestructive = true) {
                    val etPin = EditText(this).apply {
                        hint = "Joriy 4 raqamli PIN"
                        inputType = android.text.InputType.TYPE_CLASS_NUMBER or android.text.InputType.TYPE_NUMBER_VARIATION_PASSWORD
                    }
                    AlertDialog.Builder(this)
                        .setTitle("Qulfni o'chirish")
                        .setMessage("Tasdiqlash uchun joriy PIN kodni kiriting:")
                        .setView(etPin)
                        .setPositiveButton("O'chirish") { _, _ ->
                            val entered = etPin.text.toString().trim()
                            if (tm.verifyAppLockPin(entered)) {
                                tm.clearAppLock()
                                (application as? MiloApplication)?.markUnlocked()
                                Toast.makeText(this, "Ilova qulfi o'chirildi", Toast.LENGTH_SHORT).show()
                            } else {
                                Toast.makeText(this, "PIN kod noto'g'ri", Toast.LENGTH_SHORT).show()
                            }
                        }
                        .setNegativeButton("Bekor", null)
                        .show()
                }
            )
        )
    }

    private fun showExploreHubDialog() {
        showModernBottomSheet(
            title = "Kashf etish & Bo'limlar",
            subtitle = "Milo imkoniyatlariga tezkor kirish",
            actions = listOf(
                SheetAction("🎬", "Reels (Qisqa videolar)", "TikTok uslubida vertikal videolar") {
                    startActivity(Intent(this, ReelsActivity::class.java))
                },
                SheetAction("📺", "Watch Party", "Do'stlar bilan birga sinxron video ko'rish") {
                    startActivity(Intent(this, WatchPartyActivity::class.java))
                },
                SheetAction("🏆", "Reyting va Leaderboard", "Top karma, PvP g'oliblari va mualliflar") {
                    startActivity(Intent(this, LeaderboardActivity::class.java))
                },
                SheetAction("🛒", "Milo Market (Bozor)", "Mahsulotlar, raqamli fayllar va Escrow xarid") {
                    startActivity(Intent(this, uz.socialmvp.app.ui.market.MarketActivity::class.java))
                },
                SheetAction("🎟", "Tadbirlar va QR Chiptalar", "Offline/Online uchrashuvlar va QR check-in") {
                    startActivity(Intent(this, uz.socialmvp.app.ui.events.EventsActivity::class.java))
                },
                SheetAction("💼", "Milo Jobs (Ish va Frilans)", "Vakansiyalar, buyurtmalar va CV arizalar") {
                    startActivity(Intent(this, uz.socialmvp.app.ui.jobs.JobsActivity::class.java))
                },
                SheetAction("🔥", "Trendlar va Tavsiyalar", "Ommabop #hashtaglar va mualliflar") { showDiscoverDialog() },
                SheetAction("👥", "Guruhlar va Kanallar", "Muloqot guruhlari va ommaviy kanallar") {
                    startActivity(Intent(this, GroupsActivity::class.java))
                },
                SheetAction("🏛", "Qiziqish Klublari", "Mavzuli jamoalarga qo'shiling") {
                    startActivity(Intent(this, ClubsActivity::class.java))
                },
                SheetAction("🎙", "Audio Xonalar (Spaces)", "Jonli ovozli suhbatlar") {
                    startActivity(Intent(this, SpacesActivity::class.java))
                },
                SheetAction("🎥", "Jonli Efirlar (Live / PvP)", "Real vaqtdagi efirlar va janglar") {
                    startActivity(Intent(this, LiveStreamActivity::class.java))
                },
                SheetAction("📷", "Story yaratish", "24 soatlik matn yoki rasm ulashing") { showCreateStoryDialog() }
            )
        )
    }

    private fun observeState() {
        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                viewModel.uiState.collect { state ->
                    if (state.sessionExpired) {
                        redirectToLogin()
                        return@collect
                    }

                    binding.swipeRefresh.isRefreshing = state.isLoading
                    binding.tvAppBrand.text = state.appName
                    binding.btnPublish.isEnabled = !state.isSubmitting

                    if (state.unreadNotifications > 0) {
                        binding.tvNotifBadge.visibility = View.VISIBLE
                        binding.tvNotifBadge.text = state.unreadNotifications.coerceAtMost(99).toString()
                    } else {
                        binding.tvNotifBadge.visibility = View.GONE
                    }

                    if (state.unreadMessages > 0) {
                        binding.tvMsgBadge.visibility = View.VISIBLE
                        binding.tvMsgBadge.text = state.unreadMessages.coerceAtMost(99).toString()
                    } else {
                        binding.tvMsgBadge.visibility = View.GONE
                    }

                    if (state.suggestedUsers.isNotEmpty() || state.trendingTags.isNotEmpty()) {
                        binding.tvCommunityBadge.visibility = View.VISIBLE
                        binding.tvCommunityBadge.text = state.suggestedUsers.size.coerceIn(1, 9).toString()
                    } else {
                        binding.tvCommunityBadge.visibility = View.GONE
                    }

                    val avatarUrl = RetrofitClient.resolveUrl(state.myAvatarPath, viewModel.tokenManager)
                    if (avatarUrl.isNotEmpty()) {
                        binding.ivTopAvatar.load(avatarUrl) {
                            transformations(CircleCropTransformation())
                            placeholder(R.drawable.ic_avatar_default)
                            error(R.drawable.ic_avatar_default)
                        }
                        binding.ivComposerAvatar.load(avatarUrl) {
                            transformations(CircleCropTransformation())
                            placeholder(R.drawable.ic_avatar_default)
                            error(R.drawable.ic_avatar_default)
                        }
                    } else {
                        binding.ivTopAvatar.setImageResource(R.drawable.ic_avatar_default)
                        binding.ivComposerAvatar.setImageResource(R.drawable.ic_avatar_default)
                    }
                    ShopStyleHelper.applyAvatarFrame(binding.ivTopAvatar, viewModel.tokenManager.getEquippedFrame(), borderDp = 2)

                    if (state.siteAnnouncement.isNotBlank()) {
                        binding.tvSiteAnnouncement.visibility = View.VISIBLE
                        binding.tvSiteAnnouncement.text = "📢 ${state.siteAnnouncement}"
                    } else {
                        binding.tvSiteAnnouncement.visibility = View.GONE
                    }

                    val showOfflineBar = state.isOfflineMode || state.pendingOutboxCount > 0
                    binding.offlineBannerBar.visibility = if (showOfflineBar) View.VISIBLE else View.GONE
                    if (showOfflineBar) {
                        binding.tvOfflineStatus.text = when {
                            state.isOfflineMode && state.pendingOutboxCount > 0 ->
                                "📡 Oflayn rejim • ${state.pendingOutboxCount} ta post navbatda"
                            state.isOfflineMode ->
                                "📡 Oflayn rejim — keshdagi postlar ko'rsatilmoqda"
                            else ->
                                "📤 ${state.pendingOutboxCount} ta oflayn post yuborishga tayyor"
                        }
                        binding.btnSyncOffline.visibility = if (state.pendingOutboxCount > 0) View.VISIBLE else View.GONE
                    }

                    styleFeedTabs(state.feedMode)

                    if (!state.activeTag.isNullOrBlank()) {
                        binding.tagFilterRow.visibility = View.VISIBLE
                        binding.tvTagFilter.text = "#${state.activeTag} bo'yicha postlar"
                    } else {
                        binding.tagFilterRow.visibility = View.GONE
                    }

                    postAdapter.submitList(state.posts)
                    if (!state.isLoading && state.posts.isEmpty()) {
                        binding.emptyFeedBox.visibility = View.VISIBLE
                        binding.tvEmptyTitle.text = when (state.feedMode) {
                            "bookmarks" -> "Saqlangan postlar yo'q"
                            "drafts" -> "Qoralamalar bo'sh"
                            "following" -> "Obunalarda yangi post yo'q"
                            else -> "Hozircha postlar yo'q"
                        }
                        binding.tvEmptySubtitle.text = when (state.feedMode) {
                            "bookmarks" -> "Yoqtirgan postlaringizni xatcho'p bilan saqlang."
                            "drafts" -> "Qoralama postlaringiz shu yerda ko'rinadi."
                            else -> "Birinchi bo'lib fikringizni ulashing yoki yangilab ko'ring."
                        }
                    } else {
                        binding.emptyFeedBox.visibility = View.GONE
                    }
                    renderStories(state.stories)
                    renderSearchUsers(state.searchUsers)

                    state.message?.let { msg ->
                        Toast.makeText(this@FeedActivity, msg, Toast.LENGTH_SHORT).show()
                        viewModel.clearMessage()
                    }
                }
            }
        }

        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                viewModel.postCreated.collect {
                    binding.etPostContent.text?.clear()
                    selectedImages.clear()
                    selectedVideoFile = null
                    selectedVideoMime = null
                    selectedAudioFile = null
                    selectedAudioMime = null
                    pendingPollQuestion = null
                    pendingPollOptions = emptyList()
                    pendingThreadParts.clear()
                    pendingDebateTopic = null
                    pendingDebateSideA = null
                    pendingDebateSideB = null
                    pendingUnlockQ = null
                    pendingUnlockA = null
                    pendingUnlockS = null
                    pendingPriceUzs = 0L
                    pendingTeaserText = null
                    pendingGoalTitle = null
                    pendingGoalTargetUzs = 0L
                    pendingExpiresMin = null
                    pendingMaxViews = null
                    pendingStatus = "published"
                    pendingScheduleAt = null
                    binding.tvSelectedImage.visibility = View.GONE
                }
            }
        }
    }

    private fun renderSearchUsers(users: List<UserSearchItem>) {
        binding.searchUsersContainer.removeAllViews()
        if (users.isEmpty()) {
            binding.searchUsersScroll.visibility = View.GONE
            return
        }
        binding.searchUsersScroll.visibility = View.VISIBLE
        users.forEach { user ->
            val chip = TextView(this).apply {
                text = "@${user.username}"
                textSize = 13f
                setTextColor(ContextCompat.getColor(this@FeedActivity, R.color.brand_primary))
                setBackgroundResource(R.drawable.bg_chip_soft)
                setPadding(28, 12, 28, 12)
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { marginEnd = 14 }
                setOnClickListener {
                    startActivity(
                        Intent(this@FeedActivity, ProfileActivity::class.java)
                            .putExtra(ProfileActivity.EXTRA_USER_ID, user.id)
                    )
                }
            }
            binding.searchUsersContainer.addView(chip)
        }
    }

    private fun setupNotificationsAndFcm() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val granted = ContextCompat.checkSelfPermission(
                this,
                Manifest.permission.POST_NOTIFICATIONS
            ) == PackageManager.PERMISSION_GRANTED
            if (!granted) {
                notifPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }
        }

        try {
            FirebaseMessaging.getInstance().token.addOnSuccessListener { token ->
                if (!token.isNullOrBlank()) {
                    viewModel.syncFcmToken(token)
                }
            }
        } catch (_: Throwable) {
        }
    }

    private fun prepareSelectedImages(uris: List<Uri>) {
        selectedImages.clear()
        for ((idx, uri) in uris.withIndex()) {
            val mime = contentResolver.getType(uri) ?: "image/jpeg"
            if (mime !in listOf("image/jpeg", "image/png", "image/webp", "image/gif")) {
                Toast.makeText(this, "Faqat JPG, PNG, WEBP yoki GIF tanlang", Toast.LENGTH_SHORT).show()
                continue
            }
            val ext = when (mime) {
                "image/gif" -> "gif"
                "image/png" -> "png"
                "image/webp" -> "webp"
                else -> "jpg"
            }
            val tempFile = File(cacheDir, "upload_${System.currentTimeMillis()}_$idx.$ext")
            contentResolver.openInputStream(uri)?.use { input ->
                tempFile.outputStream().use { output -> input.copyTo(output) }
            }
            if (tempFile.length() > 3 * 1024 * 1024) {
                tempFile.delete()
                Toast.makeText(this, "Har bir rasm 3 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
                continue
            }
            selectedImages.add(tempFile to mime)
        }
        updateMediaBadge()
    }

    private fun prepareSelectedVideo(uri: Uri) {
        val mime = contentResolver.getType(uri) ?: "video/mp4"
        if (mime !in listOf("video/mp4", "video/webm")) {
            Toast.makeText(this, "Faqat MP4 yoki WEBM video tanlang", Toast.LENGTH_SHORT).show()
            return
        }
        val ext = if (mime == "video/webm") "webm" else "mp4"
        val tempFile = File(cacheDir, "upload_vid_${System.currentTimeMillis()}.$ext")
        contentResolver.openInputStream(uri)?.use { input ->
            tempFile.outputStream().use { output -> input.copyTo(output) }
        }
        if (tempFile.length() > 15 * 1024 * 1024) {
            tempFile.delete()
            Toast.makeText(this, "Video 15 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
            return
        }
        selectedVideoFile = tempFile
        selectedVideoMime = mime
        updateMediaBadge()
    }

    private fun updateMediaBadge() {
        val parts = mutableListOf<String>()
        if (selectedImages.isNotEmpty()) parts.add("${selectedImages.size} ta rasm")
        selectedVideoFile?.let { parts.add("Video (${it.length() / 1024} KB)") }
        selectedAudioFile?.let { parts.add("Audio") }
        pendingPollQuestion?.let { parts.add("So'rovnoma: $it") }
        if (pendingStatus == "draft") parts.add("Qoralama")
        if (pendingStatus == "scheduled" && pendingScheduleAt != null) parts.add("Reja: $pendingScheduleAt")
        if (parts.isEmpty()) {
            binding.tvSelectedImage.visibility = View.GONE
        } else {
            binding.tvSelectedImage.text = "${parts.joinToString(" • ")}   ✕"
            binding.tvSelectedImage.visibility = View.VISIBLE
        }
    }

    private fun showAddNoteDialog(post: Post) {
        val et = EditText(this).apply { hint = "Postga kontekst izoh (Subtext, 5-500 belgi)..." }
        AlertDialog.Builder(this)
            .setTitle("📝 Subtext qo'shish")
            .setView(et)
            .setPositiveButton("Qo'shish") { _, _ ->
                val txt = et.text.toString().trim()
                if (txt.length >= 5) viewModel.addContextNote(post.id, txt)
                else Toast.makeText(this, "Kamida 5 belgi yozing", Toast.LENGTH_SHORT).show()
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showScheduleDialog() {
        val opts = arrayOf("Hozir ulashish", "Qoralama sifatida saqlash", "Rejalashtirish (vaqt kiritish)")
        AlertDialog.Builder(this)
            .setTitle("Nashr holati")
            .setItems(opts) { _, which ->
                when (which) {
                    0 -> {
                        pendingStatus = "published"
                        pendingScheduleAt = null
                        updateMediaBadge()
                    }
                    1 -> {
                        pendingStatus = "draft"
                        pendingScheduleAt = null
                        updateMediaBadge()
                    }
                    2 -> {
                        val etTime = EditText(this).apply { hint = "YYYY-MM-DD HH:MM" }
                        AlertDialog.Builder(this)
                            .setTitle("Rejalashtirish vaqti")
                            .setView(etTime)
                            .setPositiveButton("Belgilash") { _, _ ->
                                val t = etTime.text.toString().trim()
                                if (t.isNotEmpty()) {
                                    pendingStatus = "scheduled"
                                    pendingScheduleAt = t
                                    updateMediaBadge()
                                }
                            }
                            .setNegativeButton("Bekor", null)
                            .show()
                    }
                }
            }
            .show()
    }

    private fun styleFeedTabs(feedMode: String) {
        val tabs = listOf(
            binding.btnTabAll to "all",
            binding.btnTabForYou to "for_you",
            binding.btnTabFollowing to "following",
            binding.btnTabBookmarks to "bookmarks",
            binding.btnTabDrafts to "drafts"
        )
        val primary = ContextCompat.getColor(this, R.color.brand_primary)
        val softBg = ContextCompat.getColor(this, R.color.surface_soft)
        val textPrim = ContextCompat.getColor(this, R.color.text_primary)
        tabs.forEach { (btn, mode) ->
            val active = feedMode == mode
            btn.backgroundTintList = ColorStateList.valueOf(if (active) primary else softBg)
            btn.setTextColor(if (active) Color.WHITE else textPrim)
        }
    }

    private fun applyLanguage() {
        val lang = viewModel.tokenManager.getLanguage()
        binding.tvNavProfile.text = Strings.get(lang, "nav_profile")
        binding.btnTabAll.text = Strings.get(lang, "tab_all")
        binding.btnTabFollowing.text = Strings.get(lang, "tab_following")
        binding.btnTabBookmarks.text = Strings.get(lang, "tab_bookmarks")
        binding.btnPublish.text = Strings.get(lang, "btn_publish")
        binding.tvAddStoryLabel.text = Strings.get(lang, "story_add").removePrefix("+ ").let {
            if (lang == "uz") "Story yaratish" else it
        }
        binding.etSearch.hint = Strings.get(lang, "hint_search")
        binding.etPostContent.hint = Strings.get(lang, "hint_post")
    }

    private fun renderStories(groups: List<StoryGroupDto>) {
        while (binding.storiesContainer.childCount > 1) {
            binding.storiesContainer.removeViewAt(1)
        }
        groups.forEach { group ->
            val cardBinding = ItemStoryBinding.inflate(layoutInflater, binding.storiesContainer, false)
            cardBinding.tvStoryUsername.text = group.username
            cardBinding.storyRingWrap.alpha = if (group.hasUnseen) 1.0f else 0.45f
            val avatarUrl = RetrofitClient.resolveUrl(group.avatarPath, viewModel.tokenManager)
            if (avatarUrl.isNotEmpty()) {
                cardBinding.ivStoryAvatar.load(avatarUrl) {
                    transformations(CircleCropTransformation())
                    placeholder(R.drawable.ic_avatar_default)
                    error(R.drawable.ic_avatar_default)
                }
            } else {
                cardBinding.ivStoryAvatar.setImageResource(R.drawable.ic_avatar_default)
            }
            cardBinding.ivStoryCover.visibility = View.GONE
            cardBinding.root.setOnClickListener { showStoryViewer(group) }
            binding.storiesContainer.addView(cardBinding.root)
        }
    }

    private fun showCreateStoryDialog() {
        pendingStoryImageFile = null
        pendingStoryImageMime = null
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 20, 44, 8)
        }
        val etText = EditText(this).apply {
            hint = "Story matni (max 300 belgi)..."
            minLines = 2
        }
        val colors = listOf("#2563EB" to "Ko'k", "#7C3AED" to "Binafsha", "#DB2777" to "Pushti", "#0F172A" to "Qora")
        var chosenBg = colors[0].first
        val colorRow = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            setPadding(0, 12, 0, 8)
        }
        val swatches = mutableListOf<Pair<String, TextView>>()
        fun updateSwatches() {
            swatches.forEach { (hex, tv) ->
                tv.alpha = if (hex == chosenBg) 1f else 0.45f
            }
        }
        colors.forEach { (hex, label) ->
            val tv = TextView(this).apply {
                text = label
                textSize = 12f
                setTextColor(Color.WHITE)
                setBackgroundColor(Color.parseColor(hex))
                setPadding(20, 10, 20, 10)
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { marginEnd = 10 }
                setOnClickListener {
                    chosenBg = hex
                    updateSwatches()
                }
            }
            swatches.add(hex to tv)
            colorRow.addView(tv)
        }
        updateSwatches()

        val tvImg = TextView(this).apply {
            textSize = 12.5f
            setTextColor(ContextCompat.getColor(this@FeedActivity, R.color.brand_primary))
            visibility = View.GONE
            setPadding(0, 6, 0, 4)
        }
        pendingStoryImageLabel = tvImg
        val btnPick = Button(this, null, android.R.attr.borderlessButtonStyle).apply {
            text = "📷 Story uchun rasm tanlash"
            isAllCaps = false
            setTextColor(ContextCompat.getColor(this@FeedActivity, R.color.brand_primary))
            setBackgroundResource(R.drawable.bg_chip_soft)
            setOnClickListener {
                (applicationContext as? MiloApplication)?.suppressNextLockOnce()
                storyImagePicker.launch("image/*")
            }
        }
        box.addView(etText)
        box.addView(colorRow)
        box.addView(tvImg)
        box.addView(btnPick)

        AlertDialog.Builder(this)
            .setTitle("Yangi 24 soatlik Story")
            .setView(box)
            .setPositiveButton("Joylash") { _, _ ->
                val txt = etText.text.toString().trim()
                val img = pendingStoryImageFile
                val mime = pendingStoryImageMime
                pendingStoryImageLabel = null
                if (txt.isNotEmpty() || img != null) {
                    viewModel.createStory(txt, chosenBg, img, mime)
                } else {
                    Toast.makeText(this, "Matn yozing yoki rasm tanlang", Toast.LENGTH_SHORT).show()
                }
            }
            .setNegativeButton("Bekor") { _, _ -> pendingStoryImageLabel = null }
            .setOnDismissListener { pendingStoryImageLabel = null }
            .show()
    }

    private fun showStoryViewer(group: StoryGroupDto) {
        val api = RetrofitClient.getApiService(viewModel.tokenManager)
        showStoryViewerDialog(
            group = group,
            resolveUrl = { RetrofitClient.resolveUrl(it, viewModel.tokenManager) },
            onViewed = { viewModel.markStoryViewed(it) },
            onDelete = { viewModel.deleteStory(it) },
            onReact = { storyId, emoji, onDone ->
                lifecycleScope.launch {
                    runCatching {
                        val res = api.reactStory(request = StoryReactRequest(storyId, emoji))
                        onDone(res.myReaction)
                        viewModel.loadStories()
                    }.onFailure { err ->
                        Toast.makeText(this@FeedActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            },
            onReply = { storyId, text ->
                lifecycleScope.launch {
                    runCatching {
                        val res = api.replyStory(request = StoryReplyRequest(storyId, text))
                        Toast.makeText(this@FeedActivity, res.message ?: "Javob yuborildi!", Toast.LENGTH_SHORT).show()
                    }.onFailure { err ->
                        Toast.makeText(this@FeedActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            },
            onShowViewers = { storyId ->
                lifecycleScope.launch {
                    runCatching {
                        val res = api.getStoryViewers(storyId = storyId)
                        if (res.viewers.isEmpty()) {
                            Toast.makeText(this@FeedActivity, "Hali hech kim ko'rmagan", Toast.LENGTH_SHORT).show()
                            return@runCatching
                        }
                        showModernBottomSheet(
                            title = "👁 Ko'rganlar (${res.viewers.size})",
                            subtitle = "Storyni tomosha qilgan foydalanuvchilar",
                            actions = res.viewers.map { v ->
                                val reactTag = if (!v.reaction.isNullOrBlank()) " ${v.reaction}" else ""
                                SheetAction("👤", "@${v.username}$reactTag", v.viewedAt) {
                                    startActivity(
                                        Intent(this@FeedActivity, ProfileActivity::class.java)
                                            .putExtra(ProfileActivity.EXTRA_USER_ID, v.id)
                                    )
                                }
                            }
                        )
                    }.onFailure { err ->
                        Toast.makeText(this@FeedActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                    }
                }
            }
        )
    }

    private fun showDiscoverDialog() {
        val state = viewModel.uiState.value
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 10)
        }
        if (state.trendingTags.isNotEmpty()) {
            val tvH = android.widget.TextView(this).apply {
                text = "Trend #hashtaglar:"
                setTypeface(typeface, android.graphics.Typeface.BOLD)
            }
            box.addView(tvH)
            state.trendingTags.forEach { t ->
                val b = Button(this, null, android.R.attr.borderlessButtonStyle).apply {
                    text = "#${t.tag} (${t.postsCount})"
                    isAllCaps = false
                    setOnClickListener { viewModel.setTagFilter(t.tag) }
                }
                box.addView(b)
            }
        }
        if (state.suggestedUsers.isNotEmpty()) {
            val tvU = android.widget.TextView(this).apply {
                text = "\nKimlarga obuna bo'lish:"
                setTypeface(typeface, android.graphics.Typeface.BOLD)
            }
            box.addView(tvU)
            state.suggestedUsers.forEach { u ->
                val b = Button(this, null, android.R.attr.borderlessButtonStyle).apply {
                    text = "+ @${u.username} (${u.followersCount})"
                    isAllCaps = false
                    setOnClickListener { viewModel.toggleFollowSuggested(u.id) }
                }
                box.addView(b)
            }
        }
        AlertDialog.Builder(this)
            .setTitle(Strings.get(viewModel.tokenManager.getLanguage(), "discover_title"))
            .setView(box)
            .setPositiveButton("Yopish", null)
            .show()
    }

    private fun showPollBuilderDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 10)
        }
        val etQ = EditText(this).apply {
            hint = "So'rovnoma savoli..."
            setText(pendingPollQuestion.orEmpty())
        }
        val et1 = EditText(this).apply {
            hint = "1-variant"
            setText(pendingPollOptions.getOrNull(0).orEmpty())
        }
        val et2 = EditText(this).apply {
            hint = "2-variant"
            setText(pendingPollOptions.getOrNull(1).orEmpty())
        }
        val et3 = EditText(this).apply {
            hint = "3-variant (ixtiyoriy)"
            setText(pendingPollOptions.getOrNull(2).orEmpty())
        }
        box.addView(etQ)
        box.addView(et1)
        box.addView(et2)
        box.addView(et3)

        AlertDialog.Builder(this)
            .setTitle("So'rovnoma tuzish")
            .setView(box)
            .setPositiveButton("Biriktirish") { _, _ ->
                val q = etQ.text.toString().trim()
                val opts = listOf(et1, et2, et3).map { it.text.toString().trim() }.filter { it.isNotEmpty() }
                if (q.isNotEmpty() && opts.size >= 2) {
                    pendingPollQuestion = q
                    pendingPollOptions = opts
                    updateMediaBadge()
                } else {
                    Toast.makeText(this, "Savol va kamida 2 ta variant kerak", Toast.LENGTH_SHORT).show()
                }
            }
            .setNeutralButton("Tozalash") { _, _ ->
                pendingPollQuestion = null
                pendingPollOptions = emptyList()
                updateMediaBadge()
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showRepostDialog(post: Post) {
        val etQuote = EditText(this).apply { hint = "Izoh qo'shing (ixtiyoriy)" }
        AlertDialog.Builder(this)
            .setTitle("Postni ulashish (Repost)")
            .setView(etQuote)
            .setPositiveButton("Ulashish") { _, _ ->
                viewModel.repost(post, etQuote.text.toString())
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showReportDialog(targetType: String, targetId: Int) {
        val etReason = EditText(this).apply { hint = "Shikoyat sababi (kamida 3 belgi)" }
        AlertDialog.Builder(this)
            .setTitle("Shikoyat yuborish")
            .setView(etReason)
            .setPositiveButton("Yuborish") { _, _ ->
                val reason = etReason.text.toString().trim()
                if (reason.length >= 3) {
                    viewModel.submitReport(targetType, targetId, reason)
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showEditPostDialog(post: Post) {
        val container = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val etContent = EditText(this).apply { setText(post.content) }
        container.addView(etContent)

        val chkRemoveImg = if (!post.imagePath.isNullOrBlank()) {
            CheckBox(this).apply { text = "Rasmni olib tashlash" }.also { container.addView(it) }
        } else null

        AlertDialog.Builder(this)
            .setTitle("Postni tahrirlash")
            .setView(container)
            .setPositiveButton("Saqlash") { _, _ ->
                viewModel.updatePost(
                    postId = post.id,
                    content = etContent.text.toString(),
                    removeImage = chkRemoveImg?.isChecked ?: false
                )
            }
            .setNegativeButton("Bekor qilish", null)
            .show()
    }

    private fun confirmDeletePost(post: Post) {
        AlertDialog.Builder(this)
            .setTitle("Postni o'chirish")
            .setMessage("Ushbu postni o'chirishga ishonchingiz komilmi?")
            .setPositiveButton("O'chirish") { _, _ ->
                viewModel.deletePost(post.id)
            }
            .setNegativeButton("Yo'q", null)
            .show()
    }

    private fun startIncomingCallPolling() {
        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                while (isActive) {
                    delay(3000)
                    checkIncomingCalls()
                }
            }
        }
    }

    private fun playIncomingRingtone() {
        runCatching {
            if (incomingRingtone == null) {
                val uri = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE)
                    ?: RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION)
                incomingRingtone = RingtoneManager.getRingtone(applicationContext, uri)?.apply {
                    audioAttributes = AudioAttributes.Builder()
                        .setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
                        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                        .build()
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                        isLooping = true
                    }
                }
            }
            if (incomingRingtone?.isPlaying != true) {
                incomingRingtone?.play()
            }
        }
    }

    private fun stopIncomingRingtone() {
        runCatching {
            if (incomingRingtone?.isPlaying == true) {
                incomingRingtone?.stop()
            }
        }
    }

    private fun checkIncomingCalls() {
        val tm = TokenManager(this)
        if (!tm.isLoggedIn()) return
        val api = RetrofitClient.getApiService(tm)
        lifecycleScope.launch {
            runCatching {
                val res = api.getIncomingCalls()
                val call = res.calls.firstOrNull()
                if (call == null) {
                    if (incomingCallDialog?.isShowing == true) {
                        incomingCallDialog?.dismiss()
                    }
                    activeIncomingCallId = 0
                    stopIncomingRingtone()
                    return@runCatching
                }
                if (call.id == activeIncomingCallId && incomingCallDialog?.isShowing == true) {
                    playIncomingRingtone()
                    return@runCatching
                }
                incomingCallDialog?.dismiss()
                activeIncomingCallId = call.id
                playIncomingRingtone()
                incomingCallDialog = AlertDialog.Builder(this@FeedActivity)
                    .setTitle("Kiruvchi ${call.callType} qo'ng'iroq")
                    .setMessage("@${call.callerUsername} qo'ng'iroq qilmoqda")
                    .setCancelable(false)
                    .setPositiveButton("Javob berish") { _, _ ->
                        stopIncomingRingtone()
                        activeIncomingCallId = 0
                        startActivity(
                            Intent(this@FeedActivity, CallActivity::class.java)
                                .putExtra(CallActivity.EXTRA_ROLE, "callee")
                                .putExtra(CallActivity.EXTRA_CALL_ID, call.id)
                                .putExtra(CallActivity.EXTRA_CALL_TYPE, call.callType)
                                .putExtra(CallActivity.EXTRA_PEER_ID, call.callerId)
                                .putExtra(CallActivity.EXTRA_PEER_NAME, call.callerUsername ?: "user")
                        )
                    }
                    .setNegativeButton("Rad etish") { _, _ ->
                        stopIncomingRingtone()
                        activeIncomingCallId = 0
                        lifecycleScope.launch {
                            runCatching { api.updateCallStatus(request = CallStatusRequest(call.id, "rejected")) }
                        }
                    }
                    .setOnDismissListener {
                        stopIncomingRingtone()
                        activeIncomingCallId = 0
                    }
                    .show()
            }
        }
    }

    private fun prepareSelectedAudio(uri: Uri) {
        val mime = contentResolver.getType(uri) ?: "audio/mp4"
        val temp = File(cacheDir, "post_audio_${System.currentTimeMillis()}.m4a")
        contentResolver.openInputStream(uri)?.use { input ->
            temp.outputStream().use { out -> input.copyTo(out) }
        }
        if (temp.length() <= 0 || temp.length() > 10 * 1024 * 1024) {
            temp.delete()
            Toast.makeText(this, "Audio 10 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
            return
        }
        selectedAudioFile = temp
        selectedAudioMime = mime
        binding.tvSelectedImage.text = "🎧 Audio tanlandi (${temp.length() / 1024} KB)"
        binding.tvSelectedImage.visibility = View.VISIBLE
    }

    private fun playPostAudio(relPath: String?) {
        if (relPath.isNullOrBlank()) return
        runCatching {
            feedMediaPlayer?.release()
            feedMediaPlayer = MediaPlayer().apply {
                setDataSource(RetrofitClient.resolveUrl(relPath, viewModel.tokenManager))
                setOnPreparedListener { it.start() }
                prepareAsync()
            }
            Toast.makeText(this, "🎧 Audio ijro etilmoqda...", Toast.LENGTH_SHORT).show()
        }.onFailure {
            Toast.makeText(this, "Audioni ochib bo'lmadi", Toast.LENGTH_SHORT).show()
        }
    }

    private fun showV7ExtrasMenu() {
        val items = arrayOf(
            "🧵 Thread ipi qo'shish",
            "⚖️ Tarafma-taraf Debat",
            "🔐 Savolli Qulf",
            "⏳ Vaqt kapsulasi",
            "🔒 Pullik post narxi (${if (pendingPriceUzs > 0) "${pendingPriceUzs} so'm" else "Bepul"})",
            "🎯 Maqsadli donat (${if (pendingGoalTargetUzs > 0) "${pendingGoalTargetUzs} so'm" else "Yo'q"})"
        )
        AlertDialog.Builder(this)
            .setTitle("Qo'shimcha post imkoniyatlari")
            .setItems(items) { _, idx ->
                when (idx) {
                    0 -> {
                        val et = EditText(this).apply { hint = "Ip davomi (2-qism)..." }
                        AlertDialog.Builder(this)
                            .setTitle("🧵 Thread qo'shish")
                            .setView(et)
                            .setPositiveButton("Biriktirish") { _, _ ->
                                val t = et.text.toString().trim()
                                if (t.isNotEmpty()) pendingThreadParts.add(t)
                            }
                            .setNeutralButton("Tozalash") { _, _ -> pendingThreadParts.clear() }
                            .show()
                    }
                    1 -> {
                        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(40, 16, 40, 8) }
                        val etT = EditText(this).apply { hint = "Debat mavzusi"; setText(pendingDebateTopic.orEmpty()) }
                        val etA = EditText(this).apply { hint = "A taraf"; setText(pendingDebateSideA.orEmpty()) }
                        val etB = EditText(this).apply { hint = "B taraf"; setText(pendingDebateSideB.orEmpty()) }
                        box.addView(etT); box.addView(etA); box.addView(etB)
                        AlertDialog.Builder(this)
                            .setTitle("⚖️ Debat")
                            .setView(box)
                            .setPositiveButton("Saqlash") { _, _ ->
                                pendingDebateTopic = etT.text.toString().trim().takeIf { it.isNotEmpty() }
                                pendingDebateSideA = etA.text.toString().trim().takeIf { it.isNotEmpty() }
                                pendingDebateSideB = etB.text.toString().trim().takeIf { it.isNotEmpty() }
                            }
                            .show()
                    }
                    2 -> {
                        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(40, 16, 40, 8) }
                        val etQ = EditText(this).apply { hint = "Savol"; setText(pendingUnlockQ.orEmpty()) }
                        val etA = EditText(this).apply { hint = "To'g'ri javob"; setText(pendingUnlockA.orEmpty()) }
                        val etS = EditText(this).apply { hint = "Yashirin Subtext"; setText(pendingUnlockS.orEmpty()) }
                        box.addView(etQ); box.addView(etA); box.addView(etS)
                        AlertDialog.Builder(this)
                            .setTitle("🔐 Savolli Qulf")
                            .setView(box)
                            .setPositiveButton("Saqlash") { _, _ ->
                                pendingUnlockQ = etQ.text.toString().trim().takeIf { it.isNotEmpty() }
                                pendingUnlockA = etA.text.toString().trim().takeIf { it.isNotEmpty() }
                                pendingUnlockS = etS.text.toString().trim().takeIf { it.isNotEmpty() }
                            }
                            .show()
                    }
                    3 -> {
                        val caps = arrayOf("Doimiy (cheksiz)", "⏳ 1 soat", "⏳ 24 soat", "👁 10 ko'rish", "👁 50 ko'rish")
                        AlertDialog.Builder(this)
                            .setTitle("⏳ Vaqt kapsulasi")
                            .setItems(caps) { _, ci ->
                                pendingExpiresMin = when (ci) { 1 -> 60; 2 -> 1440; else -> null }
                                pendingMaxViews = when (ci) { 3 -> 10; 4 -> 50; else -> null }
                            }
                            .show()
                    }
                    4 -> {
                        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(40, 16, 40, 8) }
                        val etP = EditText(this).apply {
                            hint = "Narxi (so'm, masalan 15000)"
                            inputType = android.text.InputType.TYPE_CLASS_NUMBER
                            if (pendingPriceUzs > 0) setText(pendingPriceUzs.toString())
                        }
                        val etTs = EditText(this).apply {
                            hint = "Qisqacha tizer (ixtiyoriy)"
                            setText(pendingTeaserText.orEmpty())
                        }
                        box.addView(etP); box.addView(etTs)
                        AlertDialog.Builder(this)
                            .setTitle("🔒 Pullik Post")
                            .setView(box)
                            .setPositiveButton("Saqlash") { _, _ ->
                                pendingPriceUzs = (etP.text.toString().toLongOrNull() ?: 0L).coerceAtLeast(0L)
                                pendingTeaserText = etTs.text.toString().trim().takeIf { it.isNotEmpty() }
                            }
                            .setNeutralButton("Bepul qilish") { _, _ ->
                                pendingPriceUzs = 0L
                                pendingTeaserText = null
                            }
                            .show()
                    }
                    5 -> {
                        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(40, 16, 40, 8) }
                        val etGt = EditText(this).apply {
                            hint = "Maqsad nomi (masalan: Yangi kamera)"
                            setText(pendingGoalTitle.orEmpty())
                        }
                        val etGm = EditText(this).apply {
                            hint = "Maqsad summasi (so'm)"
                            inputType = android.text.InputType.TYPE_CLASS_NUMBER
                            if (pendingGoalTargetUzs > 0) setText(pendingGoalTargetUzs.toString())
                        }
                        box.addView(etGt); box.addView(etGm)
                        AlertDialog.Builder(this)
                            .setTitle("🎯 Maqsadli Donat")
                            .setView(box)
                            .setPositiveButton("Saqlash") { _, _ ->
                                pendingGoalTitle = etGt.text.toString().trim().takeIf { it.isNotEmpty() }
                                pendingGoalTargetUzs = (etGm.text.toString().toLongOrNull() ?: 0L).coerceAtLeast(0L)
                            }
                            .setNeutralButton("O'chirish") { _, _ ->
                                pendingGoalTitle = null
                                pendingGoalTargetUzs = 0L
                            }
                            .show()
                    }
                }
            }
            .show()
    }

    private fun showUnlockDialog(post: Post) {
        val et = EditText(this).apply { hint = "Javobingiz..." }
        AlertDialog.Builder(this)
            .setTitle("🔐 ${post.unlockQuestion.orEmpty()}")
            .setView(et)
            .setPositiveButton("Ochish") { _, _ ->
                val ans = et.text.toString().trim()
                if (ans.isNotEmpty()) viewModel.unlockPost(post.id, ans)
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showDebateVoteDialog(post: Post, side: String) {
        val deb = post.debate ?: return
        val label = if (side == "A") deb.sideALabel else deb.sideBLabel
        val et = EditText(this).apply { hint = "Dalilingiz (ixtiyoriy)"; setText(deb.myArgument.orEmpty()) }
        AlertDialog.Builder(this)
            .setTitle("⚖️ $label")
            .setView(et)
            .setPositiveButton("Tasdiqlash") { _, _ ->
                viewModel.voteDebate(post.id, side, et.text.toString().trim())
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showShareCardDialog(post: Post) {
        val brand = viewModel.tokenManager.getAppName()
        val safeBrand = brand.lowercase().replace(Regex("[^a-z0-9]+"), "_").ifBlank { "milo" }
        val bmp = QrBitmapHelper.createPostShareCardBitmap(post, brand)
        val iv = ImageView(this).apply {
            setImageBitmap(bmp)
            adjustViewBounds = true
            setPadding(24, 24, 24, 8)
        }
        AlertDialog.Builder(this)
            .setTitle("🖼 $brand Karta")
            .setView(iv)
            .setPositiveButton("Galereyaga saqlash") { _, _ ->
                val uri = QrBitmapHelper.saveBitmapToGallery(this, bmp, "${safeBrand}_post_${post.id}.png", brand)
                Toast.makeText(this, if (uri != null) "Rasm saqlandi!" else "Saqlashda xatolik", Toast.LENGTH_SHORT).show()
            }
            .setNegativeButton("Yopish", null)
            .show()
    }

    private fun showDonatePostDialog(post: Post) {
        if (post.isOwner) {
            val badges = post.giftBadges.joinToString(" ") { "${it.emoji}×${it.count}" }
            val extra = if (badges.isNotBlank()) "\nStikerlar: $badges" else ""
            Toast.makeText(this, "O'z postingizga donat yubora olmaysiz (Jami: ${post.donationsTotalUzs} so'm$extra)", Toast.LENGTH_SHORT).show()
            return
        }
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 20, 40, 8)
        }
        val gifts = listOf(
            DonateGiftItem("rose", "🌹", "Atirgul", 1000, "assets/gifts/rose.gif"),
            DonateGiftItem("coffee", "☕", "Qahva", 3000, "assets/gifts/coffee.gif"),
            DonateGiftItem("heart", "💖", "Mehr", 5000, "assets/gifts/heart.gif"),
            DonateGiftItem("fire", "🔥", "Olov", 10000, "assets/gifts/fire.gif"),
            DonateGiftItem("confetti", "🎉", "Tabrik", 15000, "assets/gifts/confetti.gif"),
            DonateGiftItem("rocket", "🚀", "Raketa", 25000, "assets/gifts/rocket.gif"),
            DonateGiftItem("trophy", "🏆", "Kubok", 50000, "assets/gifts/trophy.gif"),
            DonateGiftItem("crown", "👑", "Toj", 100000, "assets/gifts/crown.gif")
        )
        var selectedGiftCode: String? = "heart"
        val tvSelectedGift = TextView(this).apply {
            text = "🎁 Tanlangan stiker: 💖 Mehr (5000 so'm)"
            textSize = 13f
            setPadding(0, 0, 0, 12)
        }
        val etAmt = EditText(this).apply {
            hint = "Summa (so'm), masalan 5000"
            setText("5000")
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val scroller = HorizontalScrollView(this).apply {
            isHorizontalScrollBarEnabled = false
            setPadding(0, 4, 0, 14)
        }
        val giftRow = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
        }
        val cardViews = mutableListOf<Pair<String?, LinearLayout>>()
        fun refreshGiftHighlight() {
            cardViews.forEach { (code, v) ->
                v.setBackgroundColor(if (code == selectedGiftCode) 0x242563EB else 0x1064748B)
            }
        }
        gifts.forEach { g ->
            val card = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                gravity = Gravity.CENTER
                setPadding(20, 14, 20, 14)
                val lp = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { setMargins(0, 0, 14, 0) }
                layoutParams = lp
            }
            val iv = ImageView(this).apply {
                layoutParams = LinearLayout.LayoutParams(110, 110)
                load(RetrofitClient.resolveUrl(g.gifUrl ?: "assets/gifts/${g.code}.gif", viewModel.tokenManager))
            }
            val tvTitle = TextView(this).apply {
                text = "${g.emoji} ${g.name}"
                textSize = 12f
                gravity = Gravity.CENTER
            }
            val tvPrice = TextView(this).apply {
                text = "${g.uzs} so'm"
                textSize = 11f
                gravity = Gravity.CENTER
                alpha = 0.72f
            }
            card.addView(iv)
            card.addView(tvTitle)
            card.addView(tvPrice)
            card.setOnClickListener {
                selectedGiftCode = g.code
                etAmt.setText(g.uzs.toString())
                tvSelectedGift.text = "🎁 Tanlangan stiker: ${g.emoji} ${g.name} (${g.uzs} so'm)"
                refreshGiftHighlight()
            }
            cardViews.add(g.code to card)
            giftRow.addView(card)
        }
        val noneCard = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER
            setPadding(20, 14, 20, 14)
        }
        noneCard.addView(TextView(this).apply {
            text = "💎\nStikersiz"
            textSize = 12f
            gravity = Gravity.CENTER
        })
        noneCard.setOnClickListener {
            selectedGiftCode = null
            tvSelectedGift.text = "💎 Erkin summa (stikersiz donat)"
            refreshGiftHighlight()
        }
        cardViews.add(null to noneCard)
        giftRow.addView(noneCard)
        refreshGiftHighlight()
        scroller.addView(giftRow)

        val etMsg = EditText(this).apply {
            hint = "Rahmat xabari (ixtiyoriy)"
        }
        box.addView(tvSelectedGift)
        box.addView(scroller)
        box.addView(etAmt)
        box.addView(etMsg)

        AlertDialog.Builder(this)
            .setTitle("🎁 @${post.username} ga Gift & Donat")
            .setView(box)
            .setPositiveButton("💳 Hamyon") { _, _ ->
                val amt = etAmt.text.toString().toLongOrNull() ?: 5000L
                val msg = etMsg.text.toString().trim()
                val chosenGift = gifts.find { it.code == selectedGiftCode }
                val api = RetrofitClient.getApiService(viewModel.tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val r = api.donatePost(request = DonatePostRequest(post.id, amt, msg, selectedGiftCode))
                        val gObj = r.sentGift ?: chosenGift
                        val gifPath = gObj?.gifUrl?.takeIf { it.isNotBlank() }
                            ?: ShopStyleHelper.giftGifAssetPath(gObj?.code ?: selectedGiftCode)
                        showGiftCelebration(
                            gifUrl = RetrofitClient.resolveUrl(gifPath, viewModel.tokenManager),
                            emoji = gObj?.emoji ?: "💎",
                            title = "${gObj?.emoji ?: "💎"} ${gObj?.name ?: "Donat"} yuborildi!",
                            subtitle = "@${post.username} ga • $amt so'm"
                        )
                        viewModel.loadFeed(refresh = true)
                    }.onFailure {
                        Toast.makeText(this@FeedActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNeutralButton("Payme") { _, _ ->
                val amt = etAmt.text.toString().toLongOrNull() ?: 5000L
                startGatewayDonate(post, "payme", amt, etMsg.text.toString().trim(), selectedGiftCode, gifts.find { it.code == selectedGiftCode })
            }
            .setNegativeButton("CLICK") { _, _ ->
                val amt = etAmt.text.toString().toLongOrNull() ?: 5000L
                startGatewayDonate(post, "click", amt, etMsg.text.toString().trim(), selectedGiftCode, gifts.find { it.code == selectedGiftCode })
            }
            .show()
    }

    private fun startGatewayDonate(
        post: Post,
        provider: String,
        amountUzs: Long,
        message: String,
        giftCode: String? = null,
        giftMeta: DonateGiftItem? = null
    ) {
        val api = RetrofitClient.getApiService(viewModel.tokenManager)
        lifecycleScope.launch {
            runCatching {
                val order = api.createPaymentOrder(
                    request = CreateOrderRequest(
                        provider = provider,
                        purpose = "post_donate",
                        amountUzs = amountUzs,
                        postId = post.id,
                        message = message.ifBlank { null },
                        giftCode = giftCode
                    )
                )
                if (!order.checkoutUrl.isNullOrBlank()) {
                    startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(order.checkoutUrl)))
                }
                if (order.sandboxMode) {
                    AlertDialog.Builder(this@FeedActivity)
                        .setTitle("${provider.uppercase()} Test To'lov")
                        .setMessage("Buyurtma: ${order.transaction.orderCode}\nSumma: ${order.transaction.amountUzs} so'm")
                        .setPositiveButton("Tasdiqlash") { _, _ ->
                            lifecycleScope.launch {
                                runCatching {
                                    api.confirmSandboxPayment(request = ConfirmSandboxRequest(order.transaction.orderCode))
                                    val gifPath = giftMeta?.gifUrl?.takeIf { it.isNotBlank() }
                                        ?: ShopStyleHelper.giftGifAssetPath(giftMeta?.code ?: giftCode)
                                    showGiftCelebration(
                                        gifUrl = RetrofitClient.resolveUrl(gifPath, viewModel.tokenManager),
                                        emoji = giftMeta?.emoji ?: "💎",
                                        title = "${giftMeta?.emoji ?: "💎"} ${giftMeta?.name ?: "Donat"} tasdiqlandi!",
                                        subtitle = "@${post.username} ga • $amountUzs so'm"
                                    )
                                    viewModel.loadFeed(refresh = true)
                                }
                            }
                        }
                        .setNegativeButton("Yopish", null)
                        .show()
                }
            }.onFailure {
                Toast.makeText(this@FeedActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showUnlockPaidPostDialog(post: Post) {
        val api = RetrofitClient.getApiService(viewModel.tokenManager)
        AlertDialog.Builder(this)
            .setTitle("🔒 Pullik post — ${post.priceUzs} so'm")
            .setMessage("@${post.username} ning eksklyuziv postini ochish uchun to'lov usulini tanlang.")
            .setPositiveButton("💳 Hamyon") { _, _ ->
                lifecycleScope.launch {
                    runCatching {
                        val res = api.unlockPaidPost(request = PostIdPayRequest(post.id))
                        Toast.makeText(this@FeedActivity, res.message ?: "Post ochildi!", Toast.LENGTH_SHORT).show()
                        viewModel.loadFeed(refresh = true)
                    }.onFailure {
                        Toast.makeText(this@FeedActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNeutralButton("Payme") { _, _ ->
                startGatewayPaidPost(post, "payme")
            }
            .setNegativeButton("CLICK") { _, _ ->
                startGatewayPaidPost(post, "click")
            }
            .show()
    }

    private fun startGatewayPaidPost(post: Post, provider: String) {
        val api = RetrofitClient.getApiService(viewModel.tokenManager)
        lifecycleScope.launch {
            runCatching {
                val order = api.createPaymentOrder(
                    request = CreateOrderRequest(
                        provider = provider,
                        purpose = "paid_post",
                        amountUzs = post.priceUzs,
                        postId = post.id
                    )
                )
                if (!order.checkoutUrl.isNullOrBlank()) {
                    startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(order.checkoutUrl)))
                }
                if (order.sandboxMode) {
                    AlertDialog.Builder(this@FeedActivity)
                        .setTitle("${provider.uppercase()} Test To'lov")
                        .setMessage("Buyurtma: ${order.transaction.orderCode}\nSumma: ${order.transaction.amountUzs} so'm")
                        .setPositiveButton("Tasdiqlash") { _, _ ->
                            lifecycleScope.launch {
                                runCatching {
                                    val done = api.confirmSandboxPayment(request = ConfirmSandboxRequest(order.transaction.orderCode))
                                    Toast.makeText(this@FeedActivity, done.message ?: "Post ochildi!", Toast.LENGTH_SHORT).show()
                                    viewModel.loadFeed(refresh = true)
                                }
                            }
                        }
                        .setNegativeButton("Yopish", null)
                        .show()
                }
            }.onFailure {
                Toast.makeText(this@FeedActivity, it.localizedMessage ?: "Xatolik", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showFeedRemixSheet(post: Post) {
        showModernBottomSheet(
            title = "🎬 @${post.username} bilan Duet / Stitch",
            subtitle = "Javob videosini galereyadan tanlang",
            actions = listOf(
                SheetAction("🎬", "Duet video", "Asl video bilan yonma-yon javob") {
                    pendingRemixPost = post
                    pendingRemixMode = "duet"
                    (application as? MiloApplication)?.suppressNextLockOnce()
                    feedRemixVideoPicker.launch("video/*")
                },
                SheetAction("✂️", "Stitch video", "Videoning davomini yozish") {
                    pendingRemixPost = post
                    pendingRemixMode = "stitch"
                    (application as? MiloApplication)?.suppressNextLockOnce()
                    feedRemixVideoPicker.launch("video/*")
                }
            )
        )
    }

    private fun promptAndUploadFeedRemix(src: Post, mode: String, uri: Uri) {
        val et = EditText(this).apply {
            hint = "Izoh yozing..."
            setText(if (mode == "stitch") "✂️ @${src.username} bilan Stitch" else "🎬 @${src.username} bilan Duet")
        }
        AlertDialog.Builder(this)
            .setTitle(if (mode == "stitch") "✂️ Stitch joylash" else "🎬 Duet joylash")
            .setView(et)
            .setPositiveButton("Ulashish") { _, _ ->
                val temp = UploadHelper.copyUriToCacheFile(this, uri, "feed_rx", 40L * 1024L * 1024L)
                if (temp == null) {
                    Toast.makeText(this, "Video 40 MB dan oshmasligi kerak", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                viewModel.createPost(
                    content = et.text.toString().trim(),
                    videoFile = temp.first,
                    videoMime = temp.second,
                    remixOfId = src.id,
                    remixMode = mode
                )
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    override fun onDestroy() {
        postAdapter.releasePlayer()
        stopIncomingRingtone()
        runCatching { incomingCallDialog?.dismiss() }
        runCatching { feedMediaPlayer?.release() }
        super.onDestroy()
    }

    private fun redirectToLogin() {
        startActivity(Intent(this, LoginActivity::class.java))
        finish()
    }
}
