package uz.socialmvp.app.ui.feed

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.google.gson.Gson
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.SharedFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asSharedFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import retrofit2.HttpException
import uz.socialmvp.app.data.local.OfflineStore
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.ApiError
import uz.socialmvp.app.data.model.BookmarkRequest
import uz.socialmvp.app.data.model.CreateNoteRequest
import uz.socialmvp.app.data.model.DebateVoteRequest
import uz.socialmvp.app.data.model.DeleteNoteRequest
import uz.socialmvp.app.data.model.DeletePostRequest
import uz.socialmvp.app.data.model.DiscoverTagDto
import uz.socialmvp.app.data.model.FollowRequest
import uz.socialmvp.app.data.model.LikeRequest
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.model.PostIdRequest
import uz.socialmvp.app.data.model.PostViewsRequest
import uz.socialmvp.app.data.model.RegisterFcmRequest
import uz.socialmvp.app.data.model.ReportRequest
import uz.socialmvp.app.data.model.RepostRequest
import uz.socialmvp.app.data.model.StoryGroupDto
import uz.socialmvp.app.data.model.StoryIdRequest
import uz.socialmvp.app.data.model.SummarizeRequest
import uz.socialmvp.app.data.model.TranslateRequest
import uz.socialmvp.app.data.model.UnlockPostRequest
import uz.socialmvp.app.data.model.UpdatePostRequest
import uz.socialmvp.app.data.model.UserSearchItem
import uz.socialmvp.app.data.model.VoteNoteRequest
import uz.socialmvp.app.data.model.VotePollRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import java.io.File
import java.io.IOException

data class FeedUiState(
    val feedMode: String = "all",
    val activeTag: String? = null,
    val posts: List<Post> = emptyList(),
    val stories: List<StoryGroupDto> = emptyList(),
    val trendingTags: List<DiscoverTagDto> = emptyList(),
    val suggestedUsers: List<UserSearchItem> = emptyList(),
    val searchUsers: List<UserSearchItem> = emptyList(),
    val isLoading: Boolean = false,
    val isLoadingMore: Boolean = false,
    val hasMore: Boolean = false,
    val isSubmitting: Boolean = false,
    val isOfflineMode: Boolean = false,
    val pendingOutboxCount: Int = 0,
    val unreadNotifications: Int = 0,
    val unreadMessages: Int = 0,
    val isAdmin: Boolean = false,
    val siteAnnouncement: String = "",
    val appName: String = "Milo",
    val myUsername: String = "",
    val myAvatarPath: String? = null,
    val sessionExpired: Boolean = false,
    val message: String? = null
)

class FeedViewModel(application: Application) : AndroidViewModel(application) {

    val tokenManager = TokenManager(application)
    private val offlineStore = OfflineStore(application)
    private val api = RetrofitClient.getApiService(tokenManager)
    private val gson = Gson()

    private val _uiState = MutableStateFlow(
        FeedUiState(
            posts = offlineStore.loadFeed("all"),
            stories = offlineStore.loadStories(),
            pendingOutboxCount = offlineStore.countPendingItems(OfflineStore.KIND_POST),
            appName = tokenManager.getAppName(),
            myUsername = tokenManager.getUsername().orEmpty(),
            myAvatarPath = tokenManager.getAvatarPath()
        )
    )
    val uiState: StateFlow<FeedUiState> = _uiState.asStateFlow()

    private val _postCreated = MutableSharedFlow<Unit>()
    val postCreated: SharedFlow<Unit> = _postCreated.asSharedFlow()

    private var currentOffset = 0
    private val pageLimit = 10

    init {
        if (tokenManager.isLoggedIn()) {
            loadFeed(refresh = true)
            loadStories()
            loadDiscover()
            refreshBadges()
        }
    }

    fun setFeedMode(mode: String) {
        if (_uiState.value.feedMode == mode) return
        val cachedForMode = if (_uiState.value.activeTag == null) offlineStore.loadFeed(mode) else emptyList()
        _uiState.value = _uiState.value.copy(
            feedMode = mode,
            posts = if (cachedForMode.isNotEmpty()) cachedForMode else _uiState.value.posts
        )
        loadFeed(refresh = true)
    }

    fun setTagFilter(tag: String?) {
        val cleaned = tag?.trim()?.removePrefix("#")?.lowercase()?.takeIf { it.isNotEmpty() }
        _uiState.value = _uiState.value.copy(activeTag = cleaned)
        loadFeed(refresh = true)
    }

    fun loadFeed(refresh: Boolean = false) {
        val state = _uiState.value
        if (state.isLoading || state.isLoadingMore) return
        if (!refresh && !state.hasMore) return

        viewModelScope.launch {
            if (refresh) {
                currentOffset = 0
                _uiState.value = _uiState.value.copy(isLoading = true, message = null)
            } else {
                _uiState.value = _uiState.value.copy(isLoadingMore = true, message = null)
            }

            try {
                if (refresh && offlineStore.countPendingItems(OfflineStore.KIND_POST) > 0) {
                    syncPendingPostsInternal()
                }
                val res = api.getPosts(
                    feed = _uiState.value.feedMode,
                    tag = _uiState.value.activeTag,
                    limit = pageLimit,
                    offset = currentOffset
                )
                val merged = if (refresh) res.posts else _uiState.value.posts + res.posts
                currentOffset = merged.size
                if (refresh && _uiState.value.activeTag == null) {
                    offlineStore.saveFeed(_uiState.value.feedMode, merged)
                }
                _uiState.value = _uiState.value.copy(
                    posts = merged,
                    hasMore = res.pagination?.hasMore ?: false,
                    isLoading = false,
                    isLoadingMore = false,
                    isOfflineMode = false
                )
                if (res.posts.isNotEmpty() && _uiState.value.feedMode != "drafts") {
                    runCatching { api.trackViews(request = PostViewsRequest(res.posts.map { it.id })) }
                }
            } catch (e: Exception) {
                if (e is IOException) {
                    val cached = if (_uiState.value.activeTag == null) offlineStore.loadFeed(_uiState.value.feedMode) else emptyList()
                    _uiState.value = _uiState.value.copy(
                        posts = if (refresh && cached.isNotEmpty()) cached else _uiState.value.posts,
                        isLoading = false,
                        isLoadingMore = false,
                        isOfflineMode = true,
                        message = if (cached.isEmpty() && _uiState.value.posts.isEmpty()) "Internet aloqasi yo'q" else null
                    )
                } else {
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        isLoadingMore = false,
                        isOfflineMode = false,
                        message = parseException(e)
                    )
                }
            }
        }
    }

    fun search(query: String) {
        val trimmed = query.trim()
        if (trimmed.isEmpty()) {
            _uiState.value = _uiState.value.copy(searchUsers = emptyList())
            loadFeed(refresh = true)
            return
        }

        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoading = true)
            try {
                val res = api.search(query = trimmed, type = "all", limit = 20)
                _uiState.value = _uiState.value.copy(
                    posts = res.posts,
                    searchUsers = res.users,
                    hasMore = false,
                    isLoading = false
                )
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(
                    isLoading = false,
                    message = parseException(e)
                )
            }
        }
    }

    fun createPost(
        content: String,
        imageFiles: List<Pair<File, String>> = emptyList(),
        videoFile: File? = null,
        videoMime: String? = null,
        audioFile: File? = null,
        audioMime: String? = null,
        pollQuestion: String? = null,
        pollOptions: List<String> = emptyList(),
        threadParts: List<String> = emptyList(),
        debateTopic: String? = null,
        debateSideA: String? = null,
        debateSideB: String? = null,
        unlockQuestion: String? = null,
        unlockAnswer: String? = null,
        unlockSecretText: String? = null,
        priceUzs: Long = 0,
        teaserText: String? = null,
        goalTitle: String? = null,
        goalTargetUzs: Long = 0,
        expiresInMinutes: Int? = null,
        maxViews: Int? = null,
        status: String = "published",
        scheduledAt: String? = null,
        remixOfId: Int? = null,
        remixMode: String? = null
    ) {
        val trimmed = content.trim()
        val pq = pollQuestion?.trim().orEmpty()
        val dt = debateTopic?.trim().orEmpty()
        if (trimmed.isEmpty() && imageFiles.isEmpty() && videoFile == null && audioFile == null && pq.isEmpty() && dt.isEmpty()) {
            _uiState.value = _uiState.value.copy(message = "Matn yozing, media, so'rovnoma yoki debat tanlang")
            return
        }

        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isSubmitting = true, message = null)
            try {
                val contentBody = trimmed.toRequestBody("text/plain".toMediaType())
                val statusBody = status.toRequestBody("text/plain".toMediaType())
                val schedBody = scheduledAt?.takeIf { it.isNotBlank() }?.toRequestBody("text/plain".toMediaType())
                val expBody = expiresInMinutes?.takeIf { it > 0 }?.toString()?.toRequestBody("text/plain".toMediaType())
                val mvBody = maxViews?.takeIf { it > 0 }?.toString()?.toRequestBody("text/plain".toMediaType())
                val pqBody = pq.takeIf { it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType())
                val poBody = if (pq.isNotEmpty() && pollOptions.size >= 2) {
                    gson.toJson(pollOptions).toRequestBody("text/plain".toMediaType())
                } else null
                val tpBody = if (threadParts.isNotEmpty()) {
                    gson.toJson(threadParts).toRequestBody("text/plain".toMediaType())
                } else null
                val dtBody = dt.takeIf { it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType())
                val daBody = debateSideA?.trim()?.takeIf { dt.isNotEmpty() && it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType())
                val dbBody = debateSideB?.trim()?.takeIf { dt.isNotEmpty() && it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType())
                val uqBody = unlockQuestion?.trim()?.takeIf { it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType())
                val uaBody = unlockAnswer?.trim()?.takeIf { it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType())
                val usBody = unlockSecretText?.trim()?.takeIf { it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType())
                val prBody = if (priceUzs >= 1000) priceUzs.toString().toRequestBody("text/plain".toMediaType()) else null
                val tsBody = if (priceUzs >= 1000) teaserText?.trim()?.takeIf { it.isNotEmpty() }?.toRequestBody("text/plain".toMediaType()) else null
                val gtBody = if (goalTargetUzs >= 1000) (goalTitle?.trim()?.ifBlank { "Maqsadli yig'im" } ?: "Maqsadli yig'im").toRequestBody("text/plain".toMediaType()) else null
                val gmBody = if (goalTargetUzs >= 1000) goalTargetUzs.toString().toRequestBody("text/plain".toMediaType()) else null
                val rxIdBody = remixOfId?.takeIf { it > 0 }?.toString()?.toRequestBody("text/plain".toMediaType())
                val rxModeBody = if (remixOfId != null && remixOfId > 0) (remixMode ?: "duet").toRequestBody("text/plain".toMediaType()) else null

                val imageParts = imageFiles.take(4).map { (file, mime) ->
                    MultipartBody.Part.createFormData("images[]", file.name, file.asRequestBody(mime.toMediaTypeOrNull()))
                }
                val videoPart = videoFile?.let { file ->
                    val mediaType = (videoMime ?: "video/mp4").toMediaTypeOrNull()
                    MultipartBody.Part.createFormData("video", file.name, file.asRequestBody(mediaType))
                }
                val audioPart = audioFile?.let { file ->
                    val mediaType = (audioMime ?: "audio/mp4").toMediaTypeOrNull()
                    MultipartBody.Part.createFormData("audio", file.name, file.asRequestBody(mediaType))
                }

                val res = api.createPost(
                    content = contentBody,
                    status = statusBody,
                    scheduledAt = schedBody,
                    expiresInMinutes = expBody,
                    maxViews = mvBody,
                    pollQuestion = pqBody,
                    pollOptions = poBody,
                    threadParts = tpBody,
                    debateTopic = dtBody,
                    debateSideA = daBody,
                    debateSideB = dbBody,
                    unlockQuestion = uqBody,
                    unlockAnswer = uaBody,
                    unlockSecretText = usBody,
                    priceUzs = prBody,
                    teaserText = tsBody,
                    goalTitle = gtBody,
                    goalTargetUzs = gmBody,
                    remixOfId = rxIdBody,
                    remixMode = rxModeBody,
                    images = imageParts,
                    video = videoPart,
                    audio = audioPart
                )
                val showInList = (status == "published" && _uiState.value.feedMode == "all")
                    || (status != "published" && _uiState.value.feedMode == "drafts")
                if (showInList) currentOffset += 1
                _uiState.value = _uiState.value.copy(
                    posts = if (showInList) listOf(res.post) + _uiState.value.posts else _uiState.value.posts,
                    isSubmitting = false,
                    isOfflineMode = false,
                    message = res.message ?: "Post saqlandi"
                )
                _postCreated.emit(Unit)
            } catch (e: Exception) {
                val canQueueTextOnly = e is IOException &&
                    trimmed.isNotEmpty() &&
                    imageFiles.isEmpty() &&
                    videoFile == null &&
                    audioFile == null &&
                    pq.isEmpty() &&
                    dt.isEmpty()
                if (canQueueTextOnly) {
                    offlineStore.enqueuePendingPost(trimmed)
                    _uiState.value = _uiState.value.copy(
                        isSubmitting = false,
                        isOfflineMode = true,
                        pendingOutboxCount = offlineStore.countPendingItems(OfflineStore.KIND_POST),
                        message = "Oflayn rejim: post navbatga saqlandi"
                    )
                    _postCreated.emit(Unit)
                } else {
                    _uiState.value = _uiState.value.copy(
                        isSubmitting = false,
                        message = parseException(e)
                    )
                }
            }
        }
    }

    fun syncOfflineQueue() {
        viewModelScope.launch {
            val sent = syncPendingPostsInternal()
            if (sent > 0) {
                _uiState.value = _uiState.value.copy(message = "$sent ta oflayn post yuborildi!")
                loadFeed(refresh = true)
            } else {
                loadFeed(refresh = true)
            }
        }
    }

    private suspend fun syncPendingPostsInternal(): Int {
        val queued = offlineStore.getPendingItems(OfflineStore.KIND_POST)
        if (queued.isEmpty()) return 0
        var sentCount = 0
        for (item in queued) {
            try {
                api.createPost(
                    content = item.content.toRequestBody("text/plain".toMediaType()),
                    status = "published".toRequestBody("text/plain".toMediaType()),
                    scheduledAt = null,
                    expiresInMinutes = null,
                    maxViews = null,
                    pollQuestion = null,
                    pollOptions = null,
                    threadParts = null,
                    debateTopic = null,
                    debateSideA = null,
                    debateSideB = null,
                    unlockQuestion = null,
                    unlockAnswer = null,
                    unlockSecretText = null,
                    priceUzs = null,
                    teaserText = null,
                    goalTitle = null,
                    goalTargetUzs = null,
                    images = emptyList(),
                    video = null,
                    audio = null
                )
                offlineStore.deletePendingItem(item.id)
                sentCount++
            } catch (e: Exception) {
                if (e is IOException) break
                // Remove malformed draft if server rejected with 4xx so queue doesn't wedge forever
                offlineStore.deletePendingItem(item.id)
            }
        }
        _uiState.value = _uiState.value.copy(
            pendingOutboxCount = offlineStore.countPendingItems(OfflineStore.KIND_POST)
        )
        return sentCount
    }

    fun pinPost(postId: Int) {
        viewModelScope.launch {
            try {
                val res = api.pinPost(request = PostIdRequest(postId))
                val updated = _uiState.value.posts.map { p ->
                    when {
                        p.id == postId -> p.copy(isPinned = res.isPinned)
                        p.isOwner && p.isPinned -> p.copy(isPinned = false)
                        else -> p
                    }
                }
                _uiState.value = _uiState.value.copy(posts = updated, message = res.message)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun publishDraft(postId: Int) {
        viewModelScope.launch {
            try {
                val res = api.publishDraft(request = PostIdRequest(postId))
                val updated = _uiState.value.posts.filterNot { it.id == postId }
                _uiState.value = _uiState.value.copy(posts = updated, message = res.message ?: "Post nashr qilindi")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun addContextNote(postId: Int, noteText: String) {
        viewModelScope.launch {
            try {
                val res = api.createNote(request = CreateNoteRequest(postId, noteText))
                val updated = _uiState.value.posts.map { if (it.id == postId) it.copy(contextNotes = res.contextNotes) else it }
                _uiState.value = _uiState.value.copy(posts = updated, message = res.message)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun voteContextNote(noteId: Int, isHelpful: Boolean) {
        viewModelScope.launch {
            try {
                val res = api.voteNote(request = VoteNoteRequest(noteId, isHelpful))
                val updated = _uiState.value.posts.map { if (it.id == res.postId) it.copy(contextNotes = res.contextNotes) else it }
                _uiState.value = _uiState.value.copy(posts = updated)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun repost(post: Post, quote: String) {
        viewModelScope.launch {
            try {
                val targetId = post.repostOfId ?: post.id
                val res = api.repost(RepostRequest(content = quote.trim(), repostOfId = targetId))
                val updated = listOf(res.post) + _uiState.value.posts.map {
                    if (it.id == post.id) it.copy(repostsCount = it.repostsCount + 1) else it
                }
                currentOffset += 1
                _uiState.value = _uiState.value.copy(posts = updated, message = "Post ulashildi")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun toggleBookmark(postId: Int) {
        viewModelScope.launch {
            try {
                val res = api.toggleBookmark(BookmarkRequest(postId))
                val updated = if (!res.bookmarked && _uiState.value.feedMode == "bookmarks") {
                    _uiState.value.posts.filterNot { it.id == postId }
                } else {
                    _uiState.value.posts.map {
                        if (it.id == postId) it.copy(isBookmarked = res.bookmarked) else it
                    }
                }
                _uiState.value = _uiState.value.copy(posts = updated)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun updatePost(postId: Int, content: String, removeImage: Boolean = false) {
        viewModelScope.launch {
            try {
                val res = api.updatePost(request = UpdatePostRequest(postId, content.trim(), removeImage))
                val updated = _uiState.value.posts.map { if (it.id == postId) res.post else it }
                _uiState.value = _uiState.value.copy(posts = updated, message = "Post yangilandi")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun deletePost(postId: Int) {
        viewModelScope.launch {
            try {
                api.deletePost(request = DeletePostRequest(postId))
                val updated = _uiState.value.posts.filterNot { it.id == postId }
                currentOffset = maxOf(0, currentOffset - 1)
                _uiState.value = _uiState.value.copy(posts = updated, message = "Post o'chirildi")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun toggleLike(postId: Int, reaction: String? = null) {
        viewModelScope.launch {
            try {
                val res = api.toggleLike(LikeRequest(postId, reaction))
                val updated = _uiState.value.posts.map { post ->
                    if (post.id == res.postId) {
                        post.copy(
                            isLiked = res.liked,
                            likesCount = res.likesCount,
                            myReaction = res.myReaction,
                            reactionsSummary = res.reactionsSummary
                        )
                    } else {
                        post
                    }
                }
                _uiState.value = _uiState.value.copy(posts = updated)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun unlockPost(postId: Int, answer: String) {
        viewModelScope.launch {
            try {
                val res = api.unlockPost(request = UnlockPostRequest(postId, answer))
                val updated = _uiState.value.posts.map {
                    if (it.id == postId) it.copy(isUnlocked = true, unlockSecretText = res.unlockSecretText) else it
                }
                _uiState.value = _uiState.value.copy(posts = updated, message = res.message ?: "Ochildi!")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun voteDebate(postId: Int, side: String, argument: String) {
        viewModelScope.launch {
            try {
                val res = api.voteDebate(request = DebateVoteRequest(postId, side, argument))
                val updated = _uiState.value.posts.map {
                    if (it.id == postId) it.copy(debate = res.debate) else it
                }
                _uiState.value = _uiState.value.copy(posts = updated, message = res.message ?: "Saqlandi!")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun translatePost(text: String, targetLang: String, onResult: (String) -> Unit) {
        viewModelScope.launch {
            try {
                val res = api.translateText(request = TranslateRequest(text, targetLang))
                onResult(res.translatedText)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun summarizePost(postId: Int, onResult: (String) -> Unit) {
        viewModelScope.launch {
            try {
                val res = api.summarizePost(request = SummarizeRequest(postId))
                onResult(res.summary)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun votePoll(optionId: Int) {
        viewModelScope.launch {
            try {
                val res = api.votePoll(request = VotePollRequest(optionId))
                val updated = _uiState.value.posts.map { post ->
                    if (post.id == res.postId) post.copy(poll = res.poll) else post
                }
                _uiState.value = _uiState.value.copy(posts = updated)
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun loadStories() {
        viewModelScope.launch {
            runCatching {
                val res = api.getStories()
                offlineStore.saveStories(res.groups)
                _uiState.value = _uiState.value.copy(stories = res.groups)
            }.onFailure {
                val cached = offlineStore.loadStories()
                if (_uiState.value.stories.isEmpty() && cached.isNotEmpty()) {
                    _uiState.value = _uiState.value.copy(stories = cached)
                }
            }
        }
    }

    fun createStory(text: String, bgColor: String = "#2563eb", imageFile: File? = null, mimeType: String? = null) {
        viewModelScope.launch {
            try {
                val imgPart = imageFile?.let { file ->
                    val mediaType = (mimeType ?: "image/jpeg").toMediaTypeOrNull()
                    MultipartBody.Part.createFormData("image", file.name, file.asRequestBody(mediaType))
                }
                api.createStory(
                    textContent = text.trim().toRequestBody("text/plain".toMediaType()),
                    bgColor = bgColor.toRequestBody("text/plain".toMediaType()),
                    image = imgPart
                )
                _uiState.value = _uiState.value.copy(message = "Story joylandi")
                loadStories()
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun markStoryViewed(storyId: Int) {
        viewModelScope.launch {
            runCatching { api.viewStory(request = StoryIdRequest(storyId)) }
        }
    }

    fun deleteStory(storyId: Int) {
        viewModelScope.launch {
            try {
                api.deleteStory(request = StoryIdRequest(storyId))
                _uiState.value = _uiState.value.copy(message = "Story o'chirildi")
                loadStories()
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun loadDiscover() {
        viewModelScope.launch {
            runCatching {
                val res = api.getDiscover()
                _uiState.value = _uiState.value.copy(
                    trendingTags = res.trendingTags,
                    suggestedUsers = res.suggestedUsers
                )
            }
        }
    }

    fun toggleFollowSuggested(userId: Int) {
        viewModelScope.launch {
            runCatching {
                api.toggleFollow(FollowRequest(userId))
                loadDiscover()
            }
        }
    }

    fun submitReport(targetType: String, targetId: Int, reason: String) {
        viewModelScope.launch {
            try {
                val res = api.submitReport(ReportRequest(targetType, targetId, reason))
                _uiState.value = _uiState.value.copy(message = res.message ?: "Shikoyat yuborildi")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = parseException(e))
            }
        }
    }

    fun refreshBadges() {
        viewModelScope.launch {
            try {
                val me = runCatching { api.getMe() }.getOrNull()
                if (me != null) {
                    tokenManager.saveRole(me.user.role)
                    tokenManager.saveAvatarPath(me.user.avatarPath)
                    if (me.appName.isNotBlank()) tokenManager.setAppName(me.appName)
                    tokenManager.setAppTagline(me.appTagline)
                }
                val notif = api.getNotifications(limit = 1, offset = 0)
                val conv = api.getConversations()
                _uiState.value = _uiState.value.copy(
                    unreadNotifications = notif.unreadCount,
                    unreadMessages = conv.totalUnread,
                    isAdmin = (me?.user?.role ?: tokenManager.getRole()) == "admin",
                    siteAnnouncement = me?.siteAnnouncement.orEmpty(),
                    appName = me?.appName?.takeIf { it.isNotBlank() } ?: tokenManager.getAppName(),
                    myUsername = me?.user?.username ?: tokenManager.getUsername().orEmpty(),
                    myAvatarPath = me?.user?.avatarPath ?: tokenManager.getAvatarPath()
                )
            } catch (_: Exception) {
            }
        }
    }

    fun syncFcmToken(fcmToken: String) {
        tokenManager.saveFcmToken(fcmToken)
        viewModelScope.launch {
            try {
                api.registerFcm(request = RegisterFcmRequest(fcmToken = fcmToken))
            } catch (_: Exception) {
            }
        }
    }

    fun logout() {
        viewModelScope.launch {
            try {
                api.logout()
            } catch (_: Exception) {
            } finally {
                offlineStore.clearAll()
                tokenManager.clearSession()
                _uiState.value = FeedUiState(sessionExpired = true)
            }
        }
    }

    fun clearMessage() {
        _uiState.value = _uiState.value.copy(message = null)
    }

    private fun parseException(e: Exception): String {
        if (e is HttpException && e.code() == 401) {
            offlineStore.clearAll()
            tokenManager.clearSession()
            _uiState.value = _uiState.value.copy(sessionExpired = true)
        }
        return RetrofitClient.parseError(e)
    }
}
