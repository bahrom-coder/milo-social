package uz.socialmvp.app.data.model

import com.google.gson.annotations.SerializedName

data class ApiError(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("error") val error: String = "Noma'lum xatolik"
)

data class BaseResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null
)

data class User(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("email") val email: String? = null,
    @SerializedName("phone") val phone: String? = null,
    @SerializedName("bio") val bio: String? = null,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("cover_path") val coverPath: String? = null,
    @SerializedName("vip_monthly_uzs") val vipMonthlyUzs: Long = 0,
    @SerializedName("is_vip_subscribed") val isVipSubscribed: Boolean = false,
    @SerializedName("is_close_friend") val isCloseFriend: Boolean = false,
    @SerializedName("role") val role: String = "user",
    @SerializedName("email_verified") val emailVerified: Boolean = false,
    @SerializedName("phone_verified") val phoneVerified: Boolean = false,
    @SerializedName("verification_status") val verificationStatus: String = "none",
    @SerializedName("is_verified") val isVerified: Boolean = false,
    @SerializedName("two_factor_enabled") val twoFactorEnabled: Boolean = false,
    @SerializedName("is_private") val isPrivate: Boolean = false,
    @SerializedName("pinned_post_id") val pinnedPostId: Int? = null,
    @SerializedName("karma_points") val karmaPoints: Int = 0,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("streak_days") val streakDays: Int = 0,
    @SerializedName("karma_level") val karmaLevel: String = "",
    @SerializedName("badges") val badges: List<String> = emptyList(),
    @SerializedName("equipped_frame") val equippedFrame: String? = null,
    @SerializedName("equipped_badge") val equippedBadge: String? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

data class RegisterRequest(
    @SerializedName("username") val username: String,
    @SerializedName("email") val email: String,
    @SerializedName("password") val password: String,
    @SerializedName("referral_code") val referralCode: String? = null
)

data class LoginRequest(
    @SerializedName("login") val login: String,
    @SerializedName("password") val password: String
)

data class AuthResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("token") val token: String? = null,
    @SerializedName("user") val user: User? = null,
    @SerializedName("requires_2fa") val requires2fa: Boolean = false,
    @SerializedName("temp_token") val tempToken: String? = null,
    @SerializedName("dev_code") val devCode: String? = null,
    @SerializedName("error") val error: String? = null
)

data class Verify2faRequest(
    @SerializedName("temp_token") val tempToken: String,
    @SerializedName("code") val code: String
)

data class Toggle2faResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("two_factor_enabled") val twoFactorEnabled: Boolean,
    @SerializedName("message") val message: String? = null
)

data class ForgotPasswordRequest(
    @SerializedName("email") val email: String? = null,
    @SerializedName("phone") val phone: String? = null
)

data class CodeMessageResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("dev_code") val devCode: String? = null
)

data class ResetPasswordRequest(
    @SerializedName("email") val email: String? = null,
    @SerializedName("phone") val phone: String? = null,
    @SerializedName("code") val code: String,
    @SerializedName("new_password") val newPassword: String
)

data class SendSmsCodeRequest(
    @SerializedName("phone") val phone: String,
    @SerializedName("purpose") val purpose: String = "register"
)

data class SendSmsCodeResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("phone") val phone: String = "",
    @SerializedName("expires_in_sec") val expiresInSec: Int = 300,
    @SerializedName("message") val message: String? = null,
    @SerializedName("dev_code") val devCode: String? = null
)

data class RegisterPhoneRequest(
    @SerializedName("username") val username: String,
    @SerializedName("phone") val phone: String,
    @SerializedName("sms_code") val smsCode: String,
    @SerializedName("password") val password: String,
    @SerializedName("referral_code") val referralCode: String? = null
)

data class LoginSmsRequest(
    @SerializedName("phone") val phone: String,
    @SerializedName("sms_code") val smsCode: String
)

data class VerifyPhoneRequest(
    @SerializedName("phone") val phone: String,
    @SerializedName("sms_code") val smsCode: String
)

data class AuthConfigResponse(
    @SerializedName("success") val success: Boolean = true,
    @SerializedName("app_name") val appName: String = "Milo",
    @SerializedName("app_tagline") val appTagline: String = "",
    @SerializedName("registration_enabled") val registrationEnabled: Boolean = true,
    @SerializedName("phone_auth_mode") val phoneAuthMode: String = "direct",
    @SerializedName("sms_required_on_register") val smsRequiredOnRegister: Boolean = false,
    @SerializedName("has_sms_gateway") val hasSmsGateway: Boolean = false,
    @SerializedName("virtual_sms_available") val virtualSmsAvailable: Boolean = false
)

data class VerifyEmailRequest(
    @SerializedName("code") val code: String
)

data class PollOptionDto(
    @SerializedName("id") val id: Int,
    @SerializedName("text") val text: String,
    @SerializedName("votes_count") val votesCount: Int = 0,
    @SerializedName("percentage") val percentage: Int = 0
)

data class PollDto(
    @SerializedName("id") val id: Int,
    @SerializedName("question") val question: String,
    @SerializedName("total_votes") val totalVotes: Int = 0,
    @SerializedName("user_voted_option_id") val userVotedOptionId: Int? = null,
    @SerializedName("options") val options: List<PollOptionDto> = emptyList()
)

data class VotePollRequest(
    @SerializedName("option_id") val optionId: Int
)

data class VotePollResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("poll") val poll: PollDto? = null
)

data class RepostOriginal(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("author_avatar") val authorAvatar: String? = null,
    @SerializedName("content") val content: String = "",
    @SerializedName("image_path") val imagePath: String? = null,
    @SerializedName("video_path") val videoPath: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class LinkPreviewDto(
    @SerializedName("url") val url: String,
    @SerializedName("domain") val domain: String = "",
    @SerializedName("title") val title: String = "",
    @SerializedName("description") val description: String = ""
)

data class ContextNoteDto(
    @SerializedName("id") val id: Int,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("author_id") val authorId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("note_text") val noteText: String,
    @SerializedName("helpful_count") val helpfulCount: Int = 0,
    @SerializedName("unhelpful_count") val unhelpfulCount: Int = 0,
    @SerializedName("my_vote") val myVote: String? = null,
    @SerializedName("is_promoted") val isPromoted: Boolean = false,
    @SerializedName("is_owner") val isOwner: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class Post(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("author_avatar") val authorAvatar: String? = null,
    @SerializedName("content") val content: String,
    @SerializedName("image_path") val imagePath: String?,
    @SerializedName("images") val images: List<String> = emptyList(),
    @SerializedName("video_path") val videoPath: String? = null,
    @SerializedName("audio_path") val audioPath: String? = null,
    @SerializedName("repost_of_id") val repostOfId: Int? = null,
    @SerializedName("repost_of") val repostOf: RepostOriginal? = null,
    @SerializedName("repost_deleted") val repostDeleted: Boolean = false,
    @SerializedName("community_id") val communityId: Int? = null,
    @SerializedName("community_name") val communityName: String? = null,
    @SerializedName("community_icon") val communityIcon: String? = null,
    @SerializedName("thread_root_id") val threadRootId: Int? = null,
    @SerializedName("thread_order") val threadOrder: Int = 1,
    @SerializedName("status") val status: String = "published",
    @SerializedName("scheduled_at") val scheduledAt: String? = null,
    @SerializedName("expires_at") val expiresAt: String? = null,
    @SerializedName("max_views") val maxViews: Int? = null,
    @SerializedName("views_count") val viewsCount: Int = 0,
    @SerializedName("is_pinned") val isPinned: Boolean = false,
    @SerializedName("link_preview") val linkPreview: LinkPreviewDto? = null,
    @SerializedName("has_unlock_secret") val hasUnlockSecret: Boolean = false,
    @SerializedName("unlock_question") val unlockQuestion: String? = null,
    @SerializedName("is_unlocked") val isUnlocked: Boolean = true,
    @SerializedName("unlock_secret_text") val unlockSecretText: String? = null,
    @SerializedName("ama_question_text") val amaQuestionText: String? = null,
    @SerializedName("thread_items") val threadItems: List<ThreadItemDto> = emptyList(),
    @SerializedName("debate") val debate: DebateDto? = null,
    @SerializedName("context_notes") val contextNotes: List<ContextNoteDto> = emptyList(),
    @SerializedName("created_at") val createdAt: String,
    @SerializedName("updated_at") val updatedAt: String? = null,
    @SerializedName("likes_count") val likesCount: Int,
    @SerializedName("comments_count") val commentsCount: Int,
    @SerializedName("reposts_count") val repostsCount: Int = 0,
    @SerializedName("is_liked") val isLiked: Boolean,
    @SerializedName("my_reaction") val myReaction: String? = null,
    @SerializedName("reactions_summary") val reactionsSummary: Map<String, Int> = emptyMap(),
    @SerializedName("poll") val poll: PollDto? = null,
    @SerializedName("is_paid") val isPaid: Boolean = false,
    @SerializedName("price_uzs") val priceUzs: Long = 0,
    @SerializedName("teaser_text") val teaserText: String? = null,
    @SerializedName("paid_buyers_count") val paidBuyersCount: Int = 0,
    @SerializedName("is_paid_locked") val isPaidLocked: Boolean = false,
    @SerializedName("is_paid_unlocked") val isPaidUnlocked: Boolean = true,
    @SerializedName("goal_title") val goalTitle: String? = null,
    @SerializedName("goal_target_uzs") val goalTargetUzs: Long = 0,
    @SerializedName("goal_percent") val goalPercent: Int = 0,
    @SerializedName("donations_total_uzs") val donationsTotalUzs: Long = 0,
    @SerializedName("donations_count") val donationsCount: Int = 0,
    @SerializedName("gift_badges") val giftBadges: List<PostGiftBadgeDto> = emptyList(),
    @SerializedName("recent_donors") val recentDonors: List<PostDonorDto> = emptyList(),
    @SerializedName("is_bookmarked") val isBookmarked: Boolean = false,
    @SerializedName("visibility") val visibility: String = "public",
    @SerializedName("is_vip") val isVip: Boolean = false,
    @SerializedName("vip_monthly_uzs") val vipMonthlyUzs: Long = 0,
    @SerializedName("is_vip_locked") val isVipLocked: Boolean = false,
    @SerializedName("quiz") val quiz: PostQuizDto? = null,
    @SerializedName("equipped_frame") val equippedFrame: String? = null,
    @SerializedName("equipped_badge") val equippedBadge: String? = null,
    @SerializedName("is_owner") val isOwner: Boolean = false,
    @SerializedName("remix_of_id") val remixOfId: Int? = null,
    @SerializedName("remix_mode") val remixMode: String? = null,
    @SerializedName("remix_of") val remixOf: RemixSourceDto? = null
)

data class PostQuizDto(
    @SerializedName("question") val question: String = "",
    @SerializedName("options") val options: List<String> = emptyList(),
    @SerializedName("reward_coins") val rewardCoins: Int = 0,
    @SerializedName("answer_idx") val answerIdx: Int? = null,
    @SerializedName("total_answers") val totalAnswers: Int = 0,
    @SerializedName("user_selected_idx") val userSelectedIdx: Int? = null,
    @SerializedName("is_correct") val isCorrect: Boolean? = null
)

data class Pagination(
    @SerializedName("limit") val limit: Int,
    @SerializedName("offset") val offset: Int,
    @SerializedName("total") val total: Int,
    @SerializedName("has_more") val hasMore: Boolean
)

data class PostsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("feed") val feed: String? = null,
    @SerializedName("tag") val tag: String? = null,
    @SerializedName("posts") val posts: List<Post> = emptyList(),
    @SerializedName("pagination") val pagination: Pagination? = null
)

data class SinglePostResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("post") val post: Post
)

data class RepostRequest(
    @SerializedName("content") val content: String,
    @SerializedName("repost_of_id") val repostOfId: Int
)

data class UpdatePostRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("content") val content: String,
    @SerializedName("remove_image") val removeImage: Boolean = false
)

data class DeletePostRequest(
    @SerializedName("post_id") val postId: Int
)

data class DeletePostResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("post_id") val postId: Int
)

data class BookmarkCollectionDto(
    @SerializedName("name") val name: String = "Umumiy",
    @SerializedName("count") val count: Int = 0
)

data class BookmarkRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("action") val action: String? = null,
    @SerializedName("collection_name") val collectionName: String? = null
)

data class BookmarkResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("bookmarked") val bookmarked: Boolean,
    @SerializedName("collection_name") val collectionName: String? = null,
    @SerializedName("collections") val collections: List<BookmarkCollectionDto> = emptyList(),
    @SerializedName("message") val message: String? = null
)

data class LikeRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("reaction") val reaction: String? = null
)

data class LikeResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("liked") val liked: Boolean,
    @SerializedName("my_reaction") val myReaction: String? = null,
    @SerializedName("likes_count") val likesCount: Int,
    @SerializedName("reactions_summary") val reactionsSummary: Map<String, Int> = emptyMap()
)

data class Comment(
    @SerializedName("id") val id: Int,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("parent_comment_id") val parentCommentId: Int? = null,
    @SerializedName("username") val username: String,
    @SerializedName("author_avatar") val authorAvatar: String? = null,
    @SerializedName("content") val content: String,
    @SerializedName("sticker") val sticker: StickerDto? = null,
    @SerializedName("created_at") val createdAt: String,
    @SerializedName("updated_at") val updatedAt: String? = null,
    @SerializedName("is_owner") val isOwner: Boolean = false,
    @SerializedName("can_delete") val canDelete: Boolean = false
)

data class CommentsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("comments") val comments: List<Comment> = emptyList()
)

data class CreateCommentRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("content") val content: String,
    @SerializedName("parent_comment_id") val parentCommentId: Int? = null,
    @SerializedName("sticker_code") val stickerCode: String? = null
)

data class CreateCommentResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("comment") val comment: Comment,
    @SerializedName("comments_count") val commentsCount: Int
)

data class UpdateCommentRequest(
    @SerializedName("comment_id") val commentId: Int,
    @SerializedName("content") val content: String
)

data class SingleCommentResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("comment") val comment: Comment
)

data class DeleteCommentRequest(
    @SerializedName("comment_id") val commentId: Int
)

data class DeleteCommentResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("comment_id") val commentId: Int,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("comments_count") val commentsCount: Int
)

data class ProfileStats(
    @SerializedName("posts_count") val postsCount: Int,
    @SerializedName("followers_count") val followersCount: Int,
    @SerializedName("following_count") val followingCount: Int,
    @SerializedName("is_following") val isFollowing: Boolean,
    @SerializedName("has_pending_request") val hasPendingRequest: Boolean = false,
    @SerializedName("pending_requests_count") val pendingRequestsCount: Int = 0,
    @SerializedName("unanswered_amas_count") val unansweredAmasCount: Int = 0,
    @SerializedName("can_view_posts") val canViewPosts: Boolean = true,
    @SerializedName("is_blocked") val isBlocked: Boolean = false,
    @SerializedName("is_self") val isSelf: Boolean
)

data class ProfileResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("user") val user: User,
    @SerializedName("stats") val stats: ProfileStats,
    @SerializedName("posts") val posts: List<Post> = emptyList(),
    @SerializedName("bookmark_collections") val bookmarkCollections: List<BookmarkCollectionDto> = emptyList(),
    @SerializedName("pagination") val pagination: Pagination? = null
)

data class UpdateProfileResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("user") val user: User
)

data class FollowRequest(
    @SerializedName("user_id") val userId: Int
)

data class FollowResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("following") val following: Boolean,
    @SerializedName("requested") val requested: Boolean = false,
    @SerializedName("followers_count") val followersCount: Int
)

data class UserSearchItem(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("bio") val bio: String? = null,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("followers_count") val followersCount: Int = 0,
    @SerializedName("is_following") val isFollowing: Boolean = false
)

data class HashtagItem(
    @SerializedName("tag") val tag: String,
    @SerializedName("posts_count") val postsCount: Int
)

data class SearchResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("query") val query: String,
    @SerializedName("users") val users: List<UserSearchItem> = emptyList(),
    @SerializedName("hashtags") val hashtags: List<HashtagItem> = emptyList(),
    @SerializedName("posts") val posts: List<Post> = emptyList()
)

data class NotificationItem(
    @SerializedName("id") val id: Int,
    @SerializedName("type") val type: String,
    @SerializedName("post_id") val postId: Int? = null,
    @SerializedName("is_read") val isRead: Boolean,
    @SerializedName("created_at") val createdAt: String,
    @SerializedName("actor_id") val actorId: Int,
    @SerializedName("actor_username") val actorUsername: String,
    @SerializedName("actor_avatar") val actorAvatar: String? = null,
    @SerializedName("post_preview") val postPreview: String? = null
)

data class NotificationsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("unread_count") val unreadCount: Int,
    @SerializedName("notifications") val notifications: List<NotificationItem> = emptyList(),
    @SerializedName("pagination") val pagination: Pagination? = null
)

data class MarkReadRequest(
    @SerializedName("id") val id: Int? = null
)

data class MarkReadResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("unread_count") val unreadCount: Int
)

data class RegisterFcmRequest(
    @SerializedName("fcm_token") val fcmToken: String,
    @SerializedName("platform") val platform: String = "android"
)

data class ConversationItem(
    @SerializedName("partner_id") val partnerId: Int,
    @SerializedName("partner_username") val partnerUsername: String,
    @SerializedName("partner_avatar") val partnerAvatar: String? = null,
    @SerializedName("partner_online") val partnerOnline: Boolean = false,
    @SerializedName("partner_last_seen") val partnerLastSeen: String? = null,
    @SerializedName("last_message") val lastMessage: String = "",
    @SerializedName("last_at") val lastAt: String = "",
    @SerializedName("unread_count") val unreadCount: Int = 0,
    @SerializedName("is_archived") val isArchived: Boolean = false,
    @SerializedName("is_muted") val isMuted: Boolean = false
)

data class ConversationsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("total_unread") val totalUnread: Int = 0,
    @SerializedName("conversations") val conversations: List<ConversationItem> = emptyList()
)

data class ChatPartner(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("is_online") val isOnline: Boolean = false,
    @SerializedName("is_typing") val isTyping: Boolean = false,
    @SerializedName("last_seen_at") val lastSeenAt: String? = null,
    @SerializedName("is_muted") val isMuted: Boolean = false
)

data class ReplyPreviewDto(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("content") val content: String
)

data class DirectMessage(
    @SerializedName("id") val id: Int,
    @SerializedName("sender_id") val senderId: Int,
    @SerializedName("receiver_id") val receiverId: Int,
    @SerializedName("reply_to_id") val replyToId: Int? = null,
    @SerializedName("reply_to") val replyTo: ReplyPreviewDto? = null,
    @SerializedName("content") val content: String = "",
    @SerializedName("image_path") val imagePath: String? = null,
    @SerializedName("audio_path") val audioPath: String? = null,
    @SerializedName("video_note_path") val videoNotePath: String? = null,
    @SerializedName("file_path") val filePath: String? = null,
    @SerializedName("file_name") val fileName: String? = null,
    @SerializedName("file_size") val fileSize: Long = 0,
    @SerializedName("forwarded_from") val forwardedFrom: String? = null,
    @SerializedName("is_pinned") val isPinned: Boolean = false,
    @SerializedName("sticker") val sticker: StickerDto? = null,
    @SerializedName("expires_at") val expiresAt: String? = null,
    @SerializedName("reactions") val reactions: List<String> = emptyList(),
    @SerializedName("message_type") val messageType: String = "normal",
    @SerializedName("is_view_once") val isViewOnce: Boolean = false,
    @SerializedName("is_viewed") val isViewed: Boolean = false,
    @SerializedName("game_data") val gameData: ChatGameDataDto? = null,
    @SerializedName("is_read") val isRead: Boolean = false,
    @SerializedName("is_deleted") val isDeleted: Boolean = false,
    @SerializedName("updated_at") val updatedAt: String? = null,
    @SerializedName("is_mine") val isMine: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class TypingRequest(
    @SerializedName("receiver_id") val receiverId: Int
)

data class ReactMessageRequest(
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("emoji") val emoji: String
)

data class ReactMessageResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("reactions") val reactions: List<String> = emptyList()
)

data class PinnedMessagePreviewDto(
    @SerializedName("id") val id: Int,
    @SerializedName("sender_username") val senderUsername: String = "",
    @SerializedName("preview") val preview: String = ""
)

data class ThreadResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("partner") val partner: ChatPartner,
    @SerializedName("pinned_message") val pinnedMessage: PinnedMessagePreviewDto? = null,
    @SerializedName("messages") val messages: List<DirectMessage> = emptyList(),
    @SerializedName("updated_messages") val updatedMessages: List<DirectMessage> = emptyList()
)

data class SendMessageResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: DirectMessage
)

data class ReportRequest(
    @SerializedName("target_type") val targetType: String,
    @SerializedName("target_id") val targetId: Int,
    @SerializedName("reason") val reason: String
)

data class BlockRequest(
    @SerializedName("user_id") val userId: Int
)

data class BlockResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("blocked") val blocked: Boolean,
    @SerializedName("message") val message: String? = null
)

// --- WebRTC Audio/Video Call & Livestream modellari ---

data class IceServerDto(
    @SerializedName("urls") val urls: String,
    @SerializedName("username") val username: String? = null,
    @SerializedName("credential") val credential: String? = null
)

data class CallStartRequest(
    @SerializedName("callee_id") val calleeId: Int,
    @SerializedName("call_type") val callType: String = "video"
)

data class CallInfo(
    @SerializedName("id") val id: Int,
    @SerializedName("caller_id") val callerId: Int = 0,
    @SerializedName("callee_id") val calleeId: Int = 0,
    @SerializedName("caller_username") val callerUsername: String? = null,
    @SerializedName("callee_username") val calleeUsername: String? = null,
    @SerializedName("call_type") val callType: String = "video",
    @SerializedName("status") val status: String = "ringing"
)

data class CallStartResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("call") val call: CallInfo,
    @SerializedName("ice_servers") val iceServers: List<IceServerDto> = emptyList()
)

data class CallStatusRequest(
    @SerializedName("call_id") val callId: Int,
    @SerializedName("status") val status: String
)

data class IncomingCallsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("calls") val calls: List<CallInfo> = emptyList()
)

data class RtcSignalDto(
    @SerializedName("id") val id: Long,
    @SerializedName("sender_id") val senderId: Int,
    @SerializedName("target_id") val targetId: Int,
    @SerializedName("signal_type") val signalType: String,
    @SerializedName("payload") val payload: String
)

data class CallPollResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("call") val call: CallInfo,
    @SerializedName("signals") val signals: List<RtcSignalDto> = emptyList(),
    @SerializedName("ice_servers") val iceServers: List<IceServerDto> = emptyList()
)

data class RtcSignalRequest(
    @SerializedName("channel_type") val channelType: String,
    @SerializedName("channel_id") val channelId: Int,
    @SerializedName("target_id") val targetId: Int,
    @SerializedName("signal_type") val signalType: String,
    @SerializedName("payload") val payload: String
)

data class LiveStreamInfo(
    @SerializedName("id") val id: Int,
    @SerializedName("host_id") val hostId: Int,
    @SerializedName("host_username") val hostUsername: String? = null,
    @SerializedName("challenger_id") val challengerId: Int? = null,
    @SerializedName("challenger_username") val challengerUsername: String? = null,
    @SerializedName("guest_id") val guestId: Int? = null,
    @SerializedName("guest_username") val guestUsername: String? = null,
    @SerializedName("is_guest") val isGuest: Boolean = false,
    @SerializedName("title") val title: String = "",
    @SerializedName("stream_mode") val streamMode: String = "solo",
    @SerializedName("pvp_status") val pvpStatus: String = "idle",
    @SerializedName("pvp_duration_sec") val pvpDurationSec: Int = 180,
    @SerializedName("remaining_sec") val remainingSec: Int = 0,
    @SerializedName("host_score") val hostScore: Int = 0,
    @SerializedName("challenger_score") val challengerScore: Int = 0,
    @SerializedName("pvp_winner") val pvpWinner: String = "none",
    @SerializedName("ticket_price_uzs") val ticketPriceUzs: Long = 0,
    @SerializedName("has_ticket") val hasTicket: Boolean = true,
    @SerializedName("is_ticket_locked") val isTicketLocked: Boolean = false,
    @SerializedName("tickets_count") val ticketsCount: Int = 0,
    @SerializedName("goal_title") val goalTitle: String? = null,
    @SerializedName("goal_target_uzs") val goalTargetUzs: Long = 0,
    @SerializedName("goal_current_uzs") val goalCurrentUzs: Long = 0,
    @SerializedName("goal_percent") val goalPercent: Int = 0,
    @SerializedName("goal_reached") val goalReached: Boolean = false,
    @SerializedName("status") val status: String = "live",
    @SerializedName("screen_sharing") val screenSharing: Boolean = false,
    @SerializedName("vod_post_id") val vodPostId: Int? = null,
    @SerializedName("vod_video_path") val vodVideoPath: String? = null,
    @SerializedName("viewers_count") val viewersCount: Int = 0,
    @SerializedName("is_host") val isHost: Boolean = false,
    @SerializedName("is_challenger") val isChallenger: Boolean = false,
    @SerializedName("is_moderator") val isModerator: Boolean = false
)

data class StreamsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("streams") val streams: List<LiveStreamInfo> = emptyList()
)

data class StreamStartRequest(
    @SerializedName("title") val title: String,
    @SerializedName("stream_mode") val streamMode: String = "solo",
    @SerializedName("pvp_duration_sec") val pvpDurationSec: Int = 180,
    @SerializedName("ticket_price_uzs") val ticketPriceUzs: Long = 0,
    @SerializedName("goal_title") val goalTitle: String? = null,
    @SerializedName("goal_target_uzs") val goalTargetUzs: Long = 0
)

data class StreamPvpVoteRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("side") val side: String,
    @SerializedName("points") val points: Int = 1
)

data class StreamStartResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("stream") val stream: LiveStreamInfo,
    @SerializedName("ice_servers") val iceServers: List<IceServerDto> = emptyList()
)

data class StreamIdRequest(
    @SerializedName("stream_id") val streamId: Int
)

data class LiveCommentDto(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("content") val content: String,
    @SerializedName("created_at") val createdAt: String = ""
)

data class StreamPollResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("stream") val stream: LiveStreamInfo,
    @SerializedName("signals") val signals: List<RtcSignalDto> = emptyList(),
    @SerializedName("comments") val comments: List<LiveCommentDto> = emptyList(),
    @SerializedName("gifts") val gifts: List<StreamGiftDto> = emptyList(),
    @SerializedName("moderators") val moderators: List<StreamModeratorDto> = emptyList(),
    @SerializedName("is_muted") val isMuted: Boolean = false
)

data class StreamCommentRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("content") val content: String
)

data class StreamCommentResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("comment") val comment: LiveCommentDto
)

// --- v5.0: Stories, Discover, Groups/Channels ---

data class StoryDto(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("text_content") val textContent: String? = null,
    @SerializedName("bg_color") val bgColor: String = "#2563eb",
    @SerializedName("image_path") val imagePath: String? = null,
    @SerializedName("video_path") val videoPath: String? = null,
    @SerializedName("visibility") val visibility: String = "public",
    @SerializedName("created_at") val createdAt: String = "",
    @SerializedName("expires_at") val expiresAt: String = "",
    @SerializedName("views_count") val viewsCount: Int = 0,
    @SerializedName("is_viewed") val isViewed: Boolean = false,
    @SerializedName("is_owner") val isOwner: Boolean = false,
    @SerializedName("my_reaction") val myReaction: String? = null,
    @SerializedName("reactions_summary") val reactionsSummary: Map<String, Int> = emptyMap()
)

data class StoryGroupDto(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("has_unseen") val hasUnseen: Boolean = false,
    @SerializedName("has_close_friends") val hasCloseFriends: Boolean = false,
    @SerializedName("stories") val stories: List<StoryDto> = emptyList()
)

data class StoriesResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("groups") val groups: List<StoryGroupDto> = emptyList()
)

data class StoryIdRequest(
    @SerializedName("story_id") val storyId: Int
)

data class CreateStoryResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("story_id") val storyId: Int = 0
)

data class DiscoverTagDto(
    @SerializedName("tag") val tag: String,
    @SerializedName("posts_count") val postsCount: Int = 0
)

data class DiscoverResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("trending_tags") val trendingTags: List<DiscoverTagDto> = emptyList(),
    @SerializedName("suggested_users") val suggestedUsers: List<UserSearchItem> = emptyList()
)

data class GroupPollOptionDto(
    @SerializedName("index") val index: Int = 0,
    @SerializedName("text") val text: String = "",
    @SerializedName("votes") val votes: Int = 0
)

data class GroupPollDto(
    @SerializedName("question") val question: String = "",
    @SerializedName("options") val options: List<GroupPollOptionDto> = emptyList(),
    @SerializedName("total_votes") val totalVotes: Int = 0,
    @SerializedName("my_vote") val myVote: Int? = null
)

data class GroupInfo(
    @SerializedName("id") val id: Int,
    @SerializedName("owner_id") val ownerId: Int = 0,
    @SerializedName("owner_username") val ownerUsername: String? = null,
    @SerializedName("name") val name: String,
    @SerializedName("description") val description: String? = null,
    @SerializedName("kind") val kind: String = "group",
    @SerializedName("members_count") val membersCount: Int = 0,
    @SerializedName("is_verified") val isVerified: Boolean = false,
    @SerializedName("is_frozen") val isFrozen: Boolean = false,
    @SerializedName("is_private") val isPrivate: Boolean = false,
    @SerializedName("slow_mode_sec") val slowModeSec: Int = 0,
    @SerializedName("rules_text") val rulesText: String? = null,
    @SerializedName("banned_words") val bannedWords: String? = null,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("invite_token") val inviteToken: String? = null,
    @SerializedName("pending_requests_count") val pendingRequestsCount: Int = 0,
    @SerializedName("is_member") val isMember: Boolean = false,
    @SerializedName("my_role") val myRole: String? = null,
    @SerializedName("is_owner") val isOwner: Boolean = false,
    @SerializedName("is_admin") val isAdmin: Boolean = false,
    @SerializedName("is_muted") val isMuted: Boolean = false,
    @SerializedName("my_muted_until") val myMutedUntil: String? = null,
    @SerializedName("my_join_pending") val myJoinPending: Boolean = false,
    @SerializedName("is_banned_me") val isBannedMe: Boolean = false,
    @SerializedName("can_post") val canPost: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class GroupsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("groups") val groups: List<GroupInfo> = emptyList()
)

data class GroupCreateRequest(
    @SerializedName("name") val name: String,
    @SerializedName("description") val description: String,
    @SerializedName("kind") val kind: String = "group",
    @SerializedName("is_private") val isPrivate: Boolean = false,
    @SerializedName("slow_mode_sec") val slowModeSec: Int = 0
)

data class GroupCreateResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("invite_token") val inviteToken: String? = null,
    @SerializedName("message") val message: String? = null
)

data class GroupIdRequest(
    @SerializedName("group_id") val groupId: Int
)

data class GroupJoinResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("joined") val joined: Boolean = false,
    @SerializedName("join_requested") val joinRequested: Boolean = false,
    @SerializedName("message") val message: String? = null
)

data class GroupReactionDto(
    @SerializedName("emoji") val emoji: String = "",
    @SerializedName("count") val count: Int = 0
)

data class GroupMessageDto(
    @SerializedName("id") val id: Int,
    @SerializedName("sender_id") val senderId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("content") val content: String = "",
    @SerializedName("image_path") val imagePath: String? = null,
    @SerializedName("audio_path") val audioPath: String? = null,
    @SerializedName("file_path") val filePath: String? = null,
    @SerializedName("file_name") val fileName: String? = null,
    @SerializedName("file_size") val fileSize: Long = 0,
    @SerializedName("forwarded_from") val forwardedFrom: String? = null,
    @SerializedName("is_pinned") val isPinned: Boolean = false,
    @SerializedName("views_count") val viewsCount: Int = 0,
    @SerializedName("is_edited") val isEdited: Boolean = false,
    @SerializedName("poll") val poll: GroupPollDto? = null,
    @SerializedName("reactions") val reactions: List<GroupReactionDto> = emptyList(),
    @SerializedName("my_reaction") val myReaction: String? = null,
    @SerializedName("is_mine") val isMine: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class GroupThreadResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("group") val group: GroupInfo,
    @SerializedName("pinned_message") val pinnedMessage: PinnedMessagePreviewDto? = null,
    @SerializedName("messages") val messages: List<GroupMessageDto> = emptyList()
)

data class GroupSendMessageResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: GroupMessageDto
)

// --- v6.0: Context Notes, Views, Pin, Sessions, Private Account, Analytics, Audio Spaces ---

data class TogglePrivateResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("is_private") val isPrivate: Boolean,
    @SerializedName("message") val message: String? = null
)

data class SessionItem(
    @SerializedName("id") val id: Int,
    @SerializedName("device_label") val deviceLabel: String = "",
    @SerializedName("ip_address") val ipAddress: String = "",
    @SerializedName("created_at") val createdAt: String = "",
    @SerializedName("last_used_at") val lastUsedAt: String = "",
    @SerializedName("is_current") val isCurrent: Boolean = false
)

data class SessionsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("sessions") val sessions: List<SessionItem> = emptyList()
)

data class RevokeSessionRequest(
    @SerializedName("session_id") val sessionId: Int? = null,
    @SerializedName("other_only") val otherOnly: Boolean = false
)

data class FollowRequestItem(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("bio") val bio: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class FollowRequestsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("requests") val requests: List<FollowRequestItem> = emptyList()
)

data class RespondFollowRequest(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("accept") val accept: Boolean
)

data class PostIdRequest(
    @SerializedName("post_id") val postId: Int
)

data class PostViewsRequest(
    @SerializedName("post_ids") val postIds: List<Int>
)

data class PinPostResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("pinned_post_id") val pinnedPostId: Int? = null,
    @SerializedName("is_pinned") val isPinned: Boolean = false,
    @SerializedName("message") val message: String? = null
)

data class CreateNoteRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("note_text") val noteText: String
)

data class VoteNoteRequest(
    @SerializedName("note_id") val noteId: Int,
    @SerializedName("is_helpful") val isHelpful: Boolean
)

data class DeleteNoteRequest(
    @SerializedName("note_id") val noteId: Int
)

data class NotesResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("context_notes") val contextNotes: List<ContextNoteDto> = emptyList()
)

data class TopPostDto(
    @SerializedName("id") val id: Int,
    @SerializedName("preview") val preview: String = "",
    @SerializedName("views_count") val viewsCount: Int = 0,
    @SerializedName("likes_count") val likesCount: Int = 0
)

data class AnalyticsSummary(
    @SerializedName("published_count") val publishedCount: Int = 0,
    @SerializedName("drafts_count") val draftsCount: Int = 0,
    @SerializedName("scheduled_count") val scheduledCount: Int = 0,
    @SerializedName("total_views") val totalViews: Int = 0,
    @SerializedName("total_likes") val totalLikes: Int = 0,
    @SerializedName("total_comments") val totalComments: Int = 0,
    @SerializedName("total_reposts") val totalReposts: Int = 0,
    @SerializedName("followers_count") val followersCount: Int = 0,
    @SerializedName("karma_points") val karmaPoints: Int = 0,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("streak_days") val streakDays: Int = 0,
    @SerializedName("karma_level") val karmaLevel: String = "",
    @SerializedName("ama_answered_count") val amaAnsweredCount: Int = 0,
    @SerializedName("top_posts") val topPosts: List<TopPostDto> = emptyList(),
    @SerializedName("daily_series") val dailySeries: List<AnalyticsDayDto> = emptyList(),
    @SerializedName("revenue") val revenue: AnalyticsRevenueDto? = null,
    @SerializedName("top_supporters") val topSupporters: List<AnalyticsSupporterDto> = emptyList()
)

data class AnalyticsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("days") val days: Int = 7,
    @SerializedName("analytics") val analytics: AnalyticsSummary
)

data class EditMessageRequest(
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("content") val content: String
)

data class DeleteMessageRequest(
    @SerializedName("message_id") val messageId: Int
)

data class AudioSpaceDto(
    @SerializedName("id") val id: Int,
    @SerializedName("host_id") val hostId: Int = 0,
    @SerializedName("host_username") val hostUsername: String = "",
    @SerializedName("title") val title: String = "",
    @SerializedName("status") val status: String = "live",
    @SerializedName("participants_count") val participantsCount: Int = 0,
    @SerializedName("speakers_count") val speakersCount: Int = 0,
    @SerializedName("is_host") val isHost: Boolean = false
)

data class SpacesResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("spaces") val spaces: List<AudioSpaceDto> = emptyList()
)

data class SpaceParticipantDto(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("role") val role: String = "listener",
    @SerializedName("hand_raised") val handRaised: Boolean = false
)

data class SpacePollResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("space") val space: AudioSpaceDto,
    @SerializedName("participants") val participants: List<SpaceParticipantDto> = emptyList(),
    @SerializedName("signals") val signals: List<RtcSignalDto> = emptyList(),
    @SerializedName("ice_servers") val iceServers: List<IceServerDto> = emptyList()
)

data class SpaceCreateRequest(
    @SerializedName("title") val title: String
)

data class SpaceCreateResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("space_id") val spaceId: Int,
    @SerializedName("ice_servers") val iceServers: List<IceServerDto> = emptyList()
)

data class SpaceIdRequest(
    @SerializedName("space_id") val spaceId: Int
)

data class SpacePromoteRequest(
    @SerializedName("space_id") val spaceId: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("role") val role: String
)

data class RaiseHandResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("hand_raised") val handRaised: Boolean = false
)

// --- v7.0: Unlock Secret, Debate, Thread, Stickers, AI Tools, AMA, Clubs ---

data class StickerDto(
    @SerializedName("code") val code: String,
    @SerializedName("emoji") val emoji: String = "",
    @SerializedName("label") val label: String = "",
    @SerializedName("bg") val bg: String = "#FFFFFF"
)

data class StickersResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("stickers") val stickers: List<StickerDto> = emptyList()
)

data class ThreadItemDto(
    @SerializedName("id") val id: Int,
    @SerializedName("thread_order") val threadOrder: Int = 2,
    @SerializedName("content") val content: String = "",
    @SerializedName("created_at") val createdAt: String = ""
)

data class DebateArgumentDto(
    @SerializedName("username") val username: String = "",
    @SerializedName("argument") val argument: String = ""
)

data class DebateDto(
    @SerializedName("topic") val topic: String = "",
    @SerializedName("side_a_label") val sideALabel: String = "",
    @SerializedName("side_b_label") val sideBLabel: String = "",
    @SerializedName("side_a_count") val sideACount: Int = 0,
    @SerializedName("side_b_count") val sideBCount: Int = 0,
    @SerializedName("my_side") val mySide: String? = null,
    @SerializedName("my_argument") val myArgument: String? = null,
    @SerializedName("recent_a") val recentA: List<DebateArgumentDto> = emptyList(),
    @SerializedName("recent_b") val recentB: List<DebateArgumentDto> = emptyList()
)

data class UnlockPostRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("answer") val answer: String
)

data class UnlockPostResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("is_unlocked") val isUnlocked: Boolean = true,
    @SerializedName("unlock_secret_text") val unlockSecretText: String = "",
    @SerializedName("message") val message: String? = null
)

data class DebateVoteRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("side") val side: String,
    @SerializedName("argument") val argument: String = ""
)

data class DebateVoteResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("post_id") val postId: Int,
    @SerializedName("debate") val debate: DebateDto? = null,
    @SerializedName("message") val message: String? = null
)

data class TranslateRequest(
    @SerializedName("text") val text: String,
    @SerializedName("target_lang") val targetLang: String = "uz"
)

data class TranslateResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("target_lang") val targetLang: String = "uz",
    @SerializedName("translated_text") val translatedText: String = "",
    @SerializedName("provider") val provider: String = "local"
)

data class SummarizeRequest(
    @SerializedName("post_id") val postId: Int
)

data class SummarizeResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("summary") val summary: String = "",
    @SerializedName("provider") val provider: String = "local"
)

data class AmaQuestionDto(
    @SerializedName("id") val id: Int,
    @SerializedName("question_text") val questionText: String = "",
    @SerializedName("answer_text") val answerText: String? = null,
    @SerializedName("is_answered") val isAnswered: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class AmaResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("inbox") val inbox: List<AmaQuestionDto> = emptyList(),
    @SerializedName("answered") val answered: List<AmaQuestionDto> = emptyList()
)

data class AskAmaRequest(
    @SerializedName("recipient_id") val recipientId: Int,
    @SerializedName("question_text") val questionText: String
)

data class AnswerAmaRequest(
    @SerializedName("ama_id") val amaId: Int,
    @SerializedName("answer_text") val answerText: String,
    @SerializedName("publish_post") val publishPost: Boolean = true
)

data class AnswerAmaResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("post") val post: Post? = null
)

data class DeleteAmaRequest(
    @SerializedName("ama_id") val amaId: Int
)

data class ClubDto(
    @SerializedName("id") val id: Int,
    @SerializedName("owner_id") val ownerId: Int = 0,
    @SerializedName("owner_username") val ownerUsername: String = "",
    @SerializedName("name") val name: String = "",
    @SerializedName("description") val description: String = "",
    @SerializedName("rules") val rules: String = "",
    @SerializedName("category") val category: String = "umumiy",
    @SerializedName("icon_emoji") val iconEmoji: String = "✨",
    @SerializedName("members_count") val membersCount: Int = 0,
    @SerializedName("posts_count") val postsCount: Int = 0,
    @SerializedName("is_member") val isMember: Boolean = false
)

data class ClubsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("clubs") val clubs: List<ClubDto> = emptyList()
)

data class SingleClubResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("club") val club: ClubDto
)

data class CreateClubRequest(
    @SerializedName("name") val name: String,
    @SerializedName("description") val description: String = "",
    @SerializedName("rules") val rules: String = "",
    @SerializedName("category") val category: String = "umumiy",
    @SerializedName("icon_emoji") val iconEmoji: String = "✨"
)

data class CreateClubResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("club_id") val clubId: Int
)

data class JoinClubRequest(
    @SerializedName("community_id") val communityId: Int
)

data class JoinClubResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("community_id") val communityId: Int,
    @SerializedName("joined") val joined: Boolean,
    @SerializedName("members_count") val membersCount: Int = 0
)

// --- v9.0: Payme, Click, Hamyon, Post Donatlari va Jonli Efir Sovg'alari ---

data class GiftCatalogItem(
    @SerializedName("code") val code: String,
    @SerializedName("emoji") val emoji: String,
    @SerializedName("name") val name: String,
    @SerializedName("coins") val coins: Int,
    @SerializedName("uzs") val uzs: Long,
    @SerializedName("gif_url") val gifUrl: String? = null
)

data class DonateGiftItem(
    @SerializedName("code") val code: String,
    @SerializedName("emoji") val emoji: String,
    @SerializedName("name") val name: String,
    @SerializedName("uzs") val uzs: Long,
    @SerializedName("gif_url") val gifUrl: String? = null,
    @SerializedName("accent") val accent: String? = null
)

data class PostGiftBadgeDto(
    @SerializedName("code") val code: String = "",
    @SerializedName("emoji") val emoji: String = "🎁",
    @SerializedName("name") val name: String = "",
    @SerializedName("gif_url") val gifUrl: String? = null,
    @SerializedName("count") val count: Int = 1
)

data class PostDonorDto(
    @SerializedName("username") val username: String = "",
    @SerializedName("amount_uzs") val amountUzs: Long = 0,
    @SerializedName("provider") val provider: String = "wallet",
    @SerializedName("message") val message: String? = null,
    @SerializedName("gift_code") val giftCode: String? = null,
    @SerializedName("gift_emoji") val giftEmoji: String? = null,
    @SerializedName("gift_name") val giftName: String? = null,
    @SerializedName("gif_url") val gifUrl: String? = null
)

data class DonateGiftsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("donate_gifts") val donateGifts: List<DonateGiftItem> = emptyList(),
    @SerializedName("gift_catalog") val giftCatalog: List<GiftCatalogItem> = emptyList()
)

data class StreamGiftDto(
    @SerializedName("id") val id: Long = 0,
    @SerializedName("sender_username") val senderUsername: String = "",
    @SerializedName("recipient_username") val recipientUsername: String = "",
    @SerializedName("pvp_side") val pvpSide: String = "none",
    @SerializedName("gift_code") val giftCode: String = "",
    @SerializedName("gift_emoji") val giftEmoji: String = "🎁",
    @SerializedName("gift_name") val giftName: String = "",
    @SerializedName("gif_url") val gifUrl: String? = null,
    @SerializedName("coins_cost") val coinsCost: Int = 0,
    @SerializedName("amount_uzs") val amountUzs: Long = 0,
    @SerializedName("quantity") val quantity: Int = 1
)

data class SendGiftRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("gift_code") val giftCode: String,
    @SerializedName("quantity") val quantity: Int = 1,
    @SerializedName("pvp_side") val pvpSide: String = "host"
)

data class SendGiftResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("gift") val gift: StreamGiftDto? = null,
    @SerializedName("stream") val stream: LiveStreamInfo? = null,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0
)

data class PaymentTxDto(
    @SerializedName("id") val id: Long = 0,
    @SerializedName("order_code") val orderCode: String = "",
    @SerializedName("provider") val provider: String = "",
    @SerializedName("purpose") val purpose: String = "",
    @SerializedName("amount_uzs") val amountUzs: Long = 0,
    @SerializedName("status") val status: String = "pending",
    @SerializedName("checkout_url") val checkoutUrl: String? = null
)

data class WalletTransferDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("sender_id") val senderId: Int = 0,
    @SerializedName("sender_username") val senderUsername: String = "",
    @SerializedName("recipient_id") val recipientId: Int = 0,
    @SerializedName("recipient_username") val recipientUsername: String = "",
    @SerializedName("currency") val currency: String = "uzs",
    @SerializedName("amount") val amount: Long = 0,
    @SerializedName("note") val note: String? = null,
    @SerializedName("is_outgoing") val isOutgoing: Boolean = true,
    @SerializedName("created_at") val createdAt: String = ""
)

data class WalletTransferRequest(
    @SerializedName("recipient_username") val recipientUsername: String,
    @SerializedName("currency") val currency: String = "uzs",
    @SerializedName("amount") val amount: Long,
    @SerializedName("note") val note: String = ""
)

data class WalletTransferResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("transfer_id") val transferId: Int = 0,
    @SerializedName("message_id") val messageId: Int = 0,
    @SerializedName("recipient_id") val recipientId: Int = 0,
    @SerializedName("recipient_username") val recipientUsername: String = "",
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("message") val message: String? = null
)

data class WalletResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("coin_price_uzs") val coinPriceUzs: Int = 100,
    @SerializedName("gifts_earned_uzs") val giftsEarnedUzs: Long = 0,
    @SerializedName("gift_catalog") val giftCatalog: List<GiftCatalogItem> = emptyList(),
    @SerializedName("donate_gifts") val donateGifts: List<DonateGiftItem> = emptyList(),
    @SerializedName("transactions") val transactions: List<PaymentTxDto> = emptyList(),
    @SerializedName("transfers") val transfers: List<WalletTransferDto> = emptyList()
)

data class CreateOrderRequest(
    @SerializedName("provider") val provider: String,
    @SerializedName("purpose") val purpose: String,
    @SerializedName("amount_uzs") val amountUzs: Long,
    @SerializedName("post_id") val postId: Int? = null,
    @SerializedName("stream_id") val streamId: Int? = null,
    @SerializedName("message") val message: String? = null,
    @SerializedName("gift_code") val giftCode: String? = null
)

data class CreateOrderResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("sandbox_mode") val sandboxMode: Boolean = false,
    @SerializedName("checkout_url") val checkoutUrl: String? = null,
    @SerializedName("transaction") val transaction: PaymentTxDto
)

data class ConfirmSandboxRequest(
    @SerializedName("order_code") val orderCode: String
)

data class DonatePostRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("amount_uzs") val amountUzs: Long,
    @SerializedName("message") val message: String = "",
    @SerializedName("gift_code") val giftCode: String? = null
)

data class PostDonationsSummaryDto(
    @SerializedName("donations_total_uzs") val donationsTotalUzs: Long = 0,
    @SerializedName("donations_count") val donationsCount: Int = 0,
    @SerializedName("gift_badges") val giftBadges: List<PostGiftBadgeDto> = emptyList()
)

data class DonatePostResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("sent_gift") val sentGift: DonateGiftItem? = null,
    @SerializedName("post_donations") val postDonations: PostDonationsSummaryDto? = null,
    @SerializedName("post") val post: Post? = null,
    @SerializedName("unlocked_post") val unlockedPost: Post? = null,
    @SerializedName("has_ticket") val hasTicket: Boolean? = null,
    @SerializedName("stream_donations") val streamDonations: StreamGoalSummaryDto? = null
)

data class PostIdPayRequest(
    @SerializedName("post_id") val postId: Int
)

data class BuyStreamTicketResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("has_ticket") val hasTicket: Boolean = false,
    @SerializedName("stream_id") val streamId: Int = 0,
    @SerializedName("message") val message: String? = null,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0
)

data class DonateStreamRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("amount_uzs") val amountUzs: Long,
    @SerializedName("message") val message: String = "",
    @SerializedName("gift_code") val giftCode: String? = null
)

data class StreamGoalSummaryDto(
    @SerializedName("goal_title") val goalTitle: String? = null,
    @SerializedName("goal_target_uzs") val goalTargetUzs: Long = 0,
    @SerializedName("goal_current_uzs") val goalCurrentUzs: Long = 0,
    @SerializedName("goal_percent") val goalPercent: Int = 0,
    @SerializedName("goal_reached") val goalReached: Boolean = false
)

data class DonateStreamResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("stream_donations") val streamDonations: StreamGoalSummaryDto? = null
)

data class BuyCoinsRequest(
    @SerializedName("coins") val coins: Int
)

data class RedeemPromoRequest(
    @SerializedName("code") val code: String
)

data class RedeemPromoResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String? = null,
    @SerializedName("reward_uzs") val rewardUzs: Long = 0,
    @SerializedName("reward_coins") val rewardCoins: Int = 0,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0
)

// --- v10.0: Admin Panel va Tizim Sozlamalari ---

data class SiteFlagsDto(
    @SerializedName("registration_enabled") val registrationEnabled: Boolean = true,
    @SerializedName("donations_enabled") val donationsEnabled: Boolean = true,
    @SerializedName("live_enabled") val liveEnabled: Boolean = true,
    @SerializedName("maintenance_mode") val maintenanceMode: Boolean = false
)

data class MeResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("app_name") val appName: String = "Milo",
    @SerializedName("app_tagline") val appTagline: String = "",
    @SerializedName("user") val user: User,
    @SerializedName("site_announcement") val siteAnnouncement: String = "",
    @SerializedName("site_flags") val siteFlags: SiteFlagsDto? = null
)

data class AdminStatsDto(
    @SerializedName("users_count") val usersCount: Int = 0,
    @SerializedName("banned_users_count") val bannedUsersCount: Int = 0,
    @SerializedName("admins_count") val adminsCount: Int = 0,
    @SerializedName("active_24h_count") val active24hCount: Int = 0,
    @SerializedName("posts_count") val postsCount: Int = 0,
    @SerializedName("comments_count") val commentsCount: Int = 0,
    @SerializedName("messages_count") val messagesCount: Int = 0,
    @SerializedName("open_reports_count") val openReportsCount: Int = 0,
    @SerializedName("active_streams_count") val activeStreamsCount: Int = 0,
    @SerializedName("pvp_streams_count") val pvpStreamsCount: Int = 0,
    @SerializedName("active_spaces_count") val activeSpacesCount: Int = 0,
    @SerializedName("clubs_count") val clubsCount: Int = 0,
    @SerializedName("groups_count") val groupsCount: Int = 0,
    @SerializedName("channels_count") val channelsCount: Int = 0,
    @SerializedName("paid_revenue_uzs") val paidRevenueUzs: Long = 0,
    @SerializedName("donations_total_uzs") val donationsTotalUzs: Long = 0,
    @SerializedName("gifts_total_uzs") val giftsTotalUzs: Long = 0
)

data class AdminReportDto(
    @SerializedName("id") val id: Int,
    @SerializedName("target_type") val targetType: String,
    @SerializedName("target_id") val targetId: Int,
    @SerializedName("target_owner_id") val targetOwnerId: Int? = null,
    @SerializedName("reason") val reason: String,
    @SerializedName("status") val status: String,
    @SerializedName("reporter_username") val reporterUsername: String,
    @SerializedName("target_preview") val targetPreview: String = "",
    @SerializedName("created_at") val createdAt: String = ""
)

data class AdminUserDto(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("email") val email: String? = null,
    @SerializedName("phone") val phone: String? = null,
    @SerializedName("role") val role: String = "user",
    @SerializedName("is_banned") val isBanned: Boolean = false,
    @SerializedName("ban_reason") val banReason: String? = null,
    @SerializedName("email_verified") val emailVerified: Boolean = false,
    @SerializedName("phone_verified") val phoneVerified: Boolean = false,
    @SerializedName("karma_points") val karmaPoints: Int = 0,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("posts_count") val postsCount: Int = 0,
    @SerializedName("sessions_count") val sessionsCount: Int = 0
)

data class AdminPostDto(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("content") val content: String = "",
    @SerializedName("status") val status: String = "published",
    @SerializedName("likes_count") val likesCount: Int = 0,
    @SerializedName("comments_count") val commentsCount: Int = 0,
    @SerializedName("donations_total_uzs") val donationsTotalUzs: Long = 0,
    @SerializedName("created_at") val createdAt: String = ""
)

data class AdminStreamDto(
    @SerializedName("id") val id: Int,
    @SerializedName("host_username") val hostUsername: String,
    @SerializedName("challenger_username") val challengerUsername: String? = null,
    @SerializedName("title") val title: String,
    @SerializedName("stream_mode") val streamMode: String = "solo",
    @SerializedName("status") val status: String = "live",
    @SerializedName("viewers_count") val viewersCount: Int = 0,
    @SerializedName("host_score") val hostScore: Int = 0,
    @SerializedName("challenger_score") val challengerScore: Int = 0
)

data class AdminSpaceDto(
    @SerializedName("id") val id: Int,
    @SerializedName("host_username") val hostUsername: String,
    @SerializedName("title") val title: String,
    @SerializedName("status") val status: String = "live",
    @SerializedName("participants_count") val participantsCount: Int = 0
)

data class AdminClubDto(
    @SerializedName("id") val id: Int,
    @SerializedName("name") val name: String,
    @SerializedName("owner_username") val ownerUsername: String,
    @SerializedName("icon_emoji") val iconEmoji: String = "✨",
    @SerializedName("members_count") val membersCount: Int = 0
)

data class AdminGroupDto(
    @SerializedName("id") val id: Int,
    @SerializedName("name") val name: String,
    @SerializedName("owner_username") val ownerUsername: String,
    @SerializedName("kind") val kind: String = "group",
    @SerializedName("invite_token") val inviteToken: String? = null,
    @SerializedName("is_verified") val isVerified: Boolean = false,
    @SerializedName("is_frozen") val isFrozen: Boolean = false,
    @SerializedName("is_private") val isPrivate: Boolean = false,
    @SerializedName("slow_mode_sec") val slowModeSec: Int = 0,
    @SerializedName("members_count") val membersCount: Int = 0,
    @SerializedName("messages_count") val messagesCount: Int = 0,
    @SerializedName("total_views") val totalViews: Int = 0,
    @SerializedName("bans_count") val bansCount: Int = 0,
    @SerializedName("pending_requests_count") val pendingRequestsCount: Int = 0
)

data class AdminPaymentTxDto(
    @SerializedName("id") val id: Long,
    @SerializedName("order_code") val orderCode: String,
    @SerializedName("payer_username") val payerUsername: String,
    @SerializedName("provider") val provider: String,
    @SerializedName("purpose") val purpose: String,
    @SerializedName("amount_uzs") val amountUzs: Long = 0,
    @SerializedName("status") val status: String
)

data class AdminPaymentSummaryDto(
    @SerializedName("total_paid_uzs") val totalPaidUzs: Long = 0,
    @SerializedName("payme_paid_uzs") val paymePaidUzs: Long = 0,
    @SerializedName("click_paid_uzs") val clickPaidUzs: Long = 0,
    @SerializedName("pending_count") val pendingCount: Int = 0,
    @SerializedName("donations_sum_uzs") val donationsSumUzs: Long = 0,
    @SerializedName("gifts_sum_uzs") val giftsSumUzs: Long = 0
)

data class AdminSettingsMapDto(
    @SerializedName("site_announcement") val siteAnnouncement: String = "",
    @SerializedName("registration_enabled") val registrationEnabled: String = "1",
    @SerializedName("donations_enabled") val donationsEnabled: String = "1",
    @SerializedName("live_enabled") val liveEnabled: String = "1",
    @SerializedName("maintenance_mode") val maintenanceMode: String = "0",
    @SerializedName("banned_words") val bannedWords: String = "",
    @SerializedName("phone_auth_mode") val phoneAuthMode: String = "direct"
)

data class AdminAuditLogDto(
    @SerializedName("id") val id: Long = 0,
    @SerializedName("admin_username") val adminUsername: String = "",
    @SerializedName("action_type") val actionType: String = "",
    @SerializedName("target_type") val targetType: String = "",
    @SerializedName("target_id") val targetId: Int = 0,
    @SerializedName("ip_address") val ipAddress: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class AdminCommentDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("post_id") val postId: Int = 0,
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("content") val content: String = "",
    @SerializedName("post_preview") val postPreview: String = "",
    @SerializedName("open_reports") val openReports: Int = 0,
    @SerializedName("created_at") val createdAt: String = ""
)

data class AdminCommentsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("comments") val comments: List<AdminCommentDto> = emptyList()
)

data class AdminAuditLogsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("audit_logs") val auditLogs: List<AdminAuditLogDto> = emptyList()
)

data class AdminUserDetailDto(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("email") val email: String? = null,
    @SerializedName("phone") val phone: String? = null,
    @SerializedName("bio") val bio: String = "",
    @SerializedName("role") val role: String = "user",
    @SerializedName("is_banned") val isBanned: Boolean = false,
    @SerializedName("email_verified") val emailVerified: Boolean = false,
    @SerializedName("phone_verified") val phoneVerified: Boolean = false,
    @SerializedName("verification_status") val verificationStatus: String = "none",
    @SerializedName("is_verified") val isVerified: Boolean = false,
    @SerializedName("two_factor_enabled") val twoFactorEnabled: Boolean = false,
    @SerializedName("karma_points") val karmaPoints: Int = 0,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("followers_count") val followersCount: Int = 0,
    @SerializedName("following_count") val followingCount: Int = 0,
    @SerializedName("posts_count") val postsCount: Int = 0,
    @SerializedName("comments_count") val commentsCount: Int = 0,
    @SerializedName("donations_sent_uzs") val donationsSentUzs: Long = 0,
    @SerializedName("donations_received_uzs") val donationsReceivedUzs: Long = 0,
    @SerializedName("sessions_count") val sessionsCount: Int = 0
)

data class AdminUserDetailResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("user") val user: AdminUserDetailDto
)

data class AdminHealthDto(
    @SerializedName("php_version") val phpVersion: String = "",
    @SerializedName("uploads_files_count") val uploadsFilesCount: Int = 0,
    @SerializedName("uploads_mb") val uploadsMb: Double = 0.0,
    @SerializedName("active_tokens_count") val activeTokensCount: Int = 0,
    @SerializedName("expired_tokens_count") val expiredTokensCount: Int = 0,
    @SerializedName("expired_otps_count") val expiredOtpsCount: Int = 0
)

data class AdminDashboardResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("stats") val stats: AdminStatsDto = AdminStatsDto(),
    @SerializedName("health") val health: AdminHealthDto? = null,
    @SerializedName("reports") val reports: List<AdminReportDto> = emptyList(),
    @SerializedName("users") val users: List<AdminUserDto> = emptyList(),
    @SerializedName("audit_logs") val auditLogs: List<AdminAuditLogDto> = emptyList(),
    @SerializedName("settings") val settings: AdminSettingsMapDto = AdminSettingsMapDto()
)

data class AdminUsersResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("users") val users: List<AdminUserDto> = emptyList()
)

data class AdminPostsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("posts") val posts: List<AdminPostDto> = emptyList()
)

data class AdminStreamsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("streams") val streams: List<AdminStreamDto> = emptyList(),
    @SerializedName("spaces") val spaces: List<AdminSpaceDto> = emptyList()
)

data class AdminCommunitiesResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("clubs") val clubs: List<AdminClubDto> = emptyList(),
    @SerializedName("groups") val groups: List<AdminGroupDto> = emptyList()
)

data class AdminPaymentsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("summary") val summary: AdminPaymentSummaryDto = AdminPaymentSummaryDto(),
    @SerializedName("transactions") val transactions: List<AdminPaymentTxDto> = emptyList()
)

data class AdminSettingsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("settings") val settings: AdminSettingsMapDto = AdminSettingsMapDto(),
    @SerializedName("message") val message: String? = null
)

data class ResolveReportRequest(
    @SerializedName("report_id") val reportId: Int,
    @SerializedName("status") val status: String
)

data class AdminBanRequest(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("reason") val reason: String = ""
)

data class AdminUserIdRequest(
    @SerializedName("user_id") val userId: Int
)

data class AdminAdjustWalletRequest(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("uzs_delta") val uzsDelta: Long,
    @SerializedName("coins_delta") val coinsDelta: Int,
    @SerializedName("karma_delta") val karmaDelta: Int,
    @SerializedName("note") val note: String = ""
)

data class AdminStreamIdRequest(
    @SerializedName("stream_id") val streamId: Int
)

data class AdminSpaceIdRequest(
    @SerializedName("space_id") val spaceId: Int
)

data class AdminClubIdRequest(
    @SerializedName("club_id") val clubId: Int
)

data class AdminGroupIdRequest(
    @SerializedName("group_id") val groupId: Int
)

data class AdminTxIdRequest(
    @SerializedName("transaction_id") val transactionId: Long
)

data class AdminSaveSettingsRequest(
    @SerializedName("registration_enabled") val registrationEnabled: Boolean,
    @SerializedName("donations_enabled") val donationsEnabled: Boolean,
    @SerializedName("live_enabled") val liveEnabled: Boolean,
    @SerializedName("maintenance_mode") val maintenanceMode: Boolean = false,
    @SerializedName("phone_auth_mode") val phoneAuthMode: String = "direct",
    @SerializedName("banned_words") val bannedWords: String = "",
    @SerializedName("site_announcement") val siteAnnouncement: String
)

data class AdminPromoDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("code") val code: String = "",
    @SerializedName("reward_uzs") val rewardUzs: Long = 0,
    @SerializedName("reward_coins") val rewardCoins: Int = 0,
    @SerializedName("max_uses") val maxUses: Int = 100,
    @SerializedName("used_count") val usedCount: Int = 0,
    @SerializedName("is_active") val isActive: Boolean = true,
    @SerializedName("note") val note: String = ""
)

data class AdminPromosResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("promos") val promos: List<AdminPromoDto> = emptyList(),
    @SerializedName("donate_gifts") val donateGifts: List<DonateGiftItem> = emptyList()
)

data class AdminCreatePromoRequest(
    @SerializedName("code") val code: String,
    @SerializedName("reward_uzs") val rewardUzs: Long = 0,
    @SerializedName("reward_coins") val rewardCoins: Int = 0,
    @SerializedName("max_uses") val maxUses: Int = 100,
    @SerializedName("days_valid") val daysValid: Int = 30,
    @SerializedName("note") val note: String = ""
)

data class AdminPromoIdRequest(
    @SerializedName("promo_id") val promoId: Int
)

data class AdminBroadcastRequest(
    @SerializedName("message") val message: String,
    @SerializedName("set_banner") val setBanner: Boolean = false,
    @SerializedName("target_username") val targetUsername: String = ""
)

data class AdminCreateUserRequest(
    @SerializedName("username") val username: String,
    @SerializedName("email") val email: String = "",
    @SerializedName("phone") val phone: String = "",
    @SerializedName("password") val password: String,
    @SerializedName("wallet_uzs") val walletUzs: Long = 0,
    @SerializedName("verified") val verified: Boolean = true
)

data class AdminResetPasswordRequest(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("new_password") val newPassword: String
)

data class AdminWarnUserRequest(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("reason") val reason: String,
    @SerializedName("report_id") val reportId: Int = 0
)

data class AdminPostStatusRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("status") val status: String
)

data class AdminCommentIdRequest(
    @SerializedName("comment_id") val commentId: Int
)

// --- v17.0 Mega-Update Modellar (Quiz, Archive, Highlights, VIP, Payouts, Watch Party, Reyting) ---

data class AnswerQuizRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("selected_idx") val selectedIdx: Int
)

data class AnswerQuizResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("is_correct") val isCorrect: Boolean = false,
    @SerializedName("reward_coins") val rewardCoins: Int = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("quiz") val quiz: PostQuizDto? = null,
    @SerializedName("message") val message: String? = null
)

data class SetPostVisibilityRequest(
    @SerializedName("post_id") val postId: Int,
    @SerializedName("visibility") val visibility: String
)

data class MessageIdRequest(
    @SerializedName("message_id") val messageId: Int
)

data class ArchiveConversationRequest(
    @SerializedName("partner_id") val partnerId: Int,
    @SerializedName("is_archived") val isArchived: Boolean
)

data class ForwardMessageRequest(
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("receiver_id") val receiverId: Int
)

data class CloseFriendCandidateDto(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("is_close_friend") val isCloseFriend: Boolean = false
)

data class CloseFriendsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("close_friends") val closeFriends: List<CloseFriendCandidateDto> = emptyList(),
    @SerializedName("candidates") val candidates: List<CloseFriendCandidateDto> = emptyList()
)

data class HighlightItemDto(
    @SerializedName("id") val id: Int,
    @SerializedName("text_content") val textContent: String? = null,
    @SerializedName("bg_color") val bgColor: String = "#2563eb",
    @SerializedName("image_path") val imagePath: String? = null,
    @SerializedName("video_path") val videoPath: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class HighlightDto(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("title") val title: String,
    @SerializedName("cover_color") val coverColor: String = "#2563eb",
    @SerializedName("cover_image") val coverImage: String? = null,
    @SerializedName("items") val items: List<HighlightItemDto> = emptyList(),
    @SerializedName("items_count") val itemsCount: Int = 0
)

data class HighlightsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("highlights") val highlights: List<HighlightDto> = emptyList()
)

data class LeaderboardEntryDto(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("karma_points") val karmaPoints: Int = 0,
    @SerializedName("streak_days") val streakDays: Int = 0,
    @SerializedName("posts_count") val postsCount: Int = 0,
    @SerializedName("level") val level: String = "",
    @SerializedName("pvp_wins") val pvpWins: Int = 0,
    @SerializedName("total_score") val totalScore: Int = 0,
    @SerializedName("total_earned_uzs") val totalEarnedUzs: Long = 0
)

data class LeaderboardResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("top_karma") val topKarma: List<LeaderboardEntryDto> = emptyList(),
    @SerializedName("top_pvp") val topPvp: List<LeaderboardEntryDto> = emptyList(),
    @SerializedName("top_creators") val topCreators: List<LeaderboardEntryDto> = emptyList()
)

data class PayoutRequestItemDto(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("amount_uzs") val amountUzs: Long = 0,
    @SerializedName("card_number") val cardNumber: String = "",
    @SerializedName("card_holder") val cardHolder: String = "",
    @SerializedName("status") val status: String = "pending",
    @SerializedName("admin_note") val adminNote: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class PayoutsResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("payouts") val payouts: List<PayoutRequestItemDto> = emptyList(),
    @SerializedName("pending_count") val pendingCount: Int = 0,
    @SerializedName("pending_total_uzs") val pendingTotalUzs: Long = 0
)

data class CreatePayoutRequest(
    @SerializedName("amount_uzs") val amountUzs: Long,
    @SerializedName("card_number") val cardNumber: String,
    @SerializedName("card_holder") val cardHolder: String
)

data class WatchPartyDto(
    @SerializedName("id") val id: Int,
    @SerializedName("host_id") val hostId: Int,
    @SerializedName("host_username") val hostUsername: String = "",
    @SerializedName("title") val title: String = "",
    @SerializedName("media_url") val mediaUrl: String = "",
    @SerializedName("is_playing") val isPlaying: Boolean = false,
    @SerializedName("playback_time") val playbackTime: Double = 0.0,
    @SerializedName("status") val status: String = "active",
    @SerializedName("is_host") val isHost: Boolean = false
)

data class WatchPartiesResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("parties") val parties: List<WatchPartyDto> = emptyList()
)

data class WatchPartyDetailResponse(
    @SerializedName("success") val success: Boolean,
    @SerializedName("party") val party: WatchPartyDto,
    @SerializedName("messages") val messages: List<LiveCommentDto> = emptyList()
)

data class CoinShopItemDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("code") val code: String,
    @SerializedName("title") val title: String = "",
    @SerializedName("description") val description: String = "",
    @SerializedName("category") val category: String = "badge",
    @SerializedName("emoji") val emoji: String = "✨",
    @SerializedName("accent_color") val accentColor: String = "#007AFF",
    @SerializedName("price_coins") val priceCoins: Int = 0,
    @SerializedName("owned") val owned: Boolean = false,
    @SerializedName("equipped") val equipped: Boolean = false
)

data class CoinShopResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("message") val message: String? = null,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("equipped_frame") val equippedFrame: String? = null,
    @SerializedName("equipped_badge") val equippedBadge: String? = null,
    @SerializedName("items") val items: List<CoinShopItemDto> = emptyList()
)

data class CoinShopActionRequest(
    @SerializedName("sub_action") val subAction: String,
    @SerializedName("item_code") val itemCode: String
)

data class StoryViewerDto(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("viewed_at") val viewedAt: String = "",
    @SerializedName("reaction") val reaction: String? = null
)

data class StoryViewersResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("viewers") val viewers: List<StoryViewerDto> = emptyList()
)

data class StoryReactRequest(
    @SerializedName("story_id") val storyId: Int,
    @SerializedName("emoji") val emoji: String
)

data class StoryReactResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("story_id") val storyId: Int = 0,
    @SerializedName("my_reaction") val myReaction: String? = null,
    @SerializedName("reactions_summary") val reactionsSummary: Map<String, Int> = emptyMap()
)

data class StoryReplyRequest(
    @SerializedName("story_id") val storyId: Int,
    @SerializedName("content") val content: String
)

data class VipStatusResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("vip_monthly_uzs") val vipMonthlyUzs: Long = 0,
    @SerializedName("is_subscribed") val isSubscribed: Boolean = false,
    @SerializedName("expires_at") val expiresAt: String? = null,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("message") val message: String? = null
)

data class CoinWheelResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("can_spin") val canSpin: Boolean = false,
    @SerializedName("seconds_until_next") val secondsUntilNext: Int = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("reward_coins") val rewardCoins: Int = 0,
    @SerializedName("reward_index") val rewardIndex: Int = 0,
    @SerializedName("rewards") val rewards: List<Int> = emptyList(),
    @SerializedName("message") val message: String? = null
)

data class WatchPartyCreateResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("party_id") val partyId: Int = 0
)

data class WatchPartySyncRequest(
    @SerializedName("sub_action") val subAction: String = "sync",
    @SerializedName("party_id") val partyId: Int,
    @SerializedName("is_playing") val isPlaying: Boolean,
    @SerializedName("playback_time") val playbackTime: Double
)

data class WatchPartyCommentRequest(
    @SerializedName("sub_action") val subAction: String = "comment",
    @SerializedName("party_id") val partyId: Int,
    @SerializedName("content") val content: String
)

data class WatchPartyActionRequest(
    @SerializedName("sub_action") val subAction: String,
    @SerializedName("party_id") val partyId: Int
)

// --- Mega Feature Pack DTOs (#1 Market, #2 Events, #4 Duet/Stitch, #5 Live Mod/VOD, #6 Studio, #7 Chat Games/ViewOnce, #8 Jobs, #9 Export) ---
data class RemixSourceDto(
    @SerializedName("id") val id: Int,
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("author_avatar") val authorAvatar: String? = null,
    @SerializedName("content") val content: String = "",
    @SerializedName("video_path") val videoPath: String? = null,
    @SerializedName("image_path") val imagePath: String? = null
)

data class ChatGameDataDto(
    @SerializedName("type") val type: String = "xo",
    @SerializedName("p1") val p1: Int = 0,
    @SerializedName("p2") val p2: Int = 0,
    @SerializedName("turn_id") val turnId: Int? = null,
    @SerializedName("board") val board: List<String?> = emptyList(),
    @SerializedName("p1_move") val p1Move: String? = null,
    @SerializedName("p2_move") val p2Move: String? = null,
    @SerializedName("winner_id") val winnerId: Int? = null,
    @SerializedName("draw") val draw: Boolean = false,
    @SerializedName("status") val status: String = "active",
    @SerializedName("bet_coins") val betCoins: Int = 0,
    @SerializedName("transfer_id") val transferId: Int = 0,
    @SerializedName("currency") val currency: String = "uzs",
    @SerializedName("amount") val amount: Long = 0,
    @SerializedName("note") val note: String? = null
)

data class ViewOnceOpenRequest(
    @SerializedName("message_id") val messageId: Int
)

data class ViewOnceOpenResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("message_id") val messageId: Int = 0,
    @SerializedName("image_path") val imagePath: String? = null,
    @SerializedName("video_note_path") val videoNotePath: String? = null
)

data class ChatGameStartRequest(
    @SerializedName("receiver_id") val receiverId: Int,
    @SerializedName("game_type") val gameType: String = "xo",
    @SerializedName("move") val move: String? = null
)

data class ChatGameMoveRequest(
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("cell") val cell: Int? = null,
    @SerializedName("move") val move: String? = null
)

data class ChatGameMoveResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("message_id") val messageId: Int = 0,
    @SerializedName("game_data") val gameData: ChatGameDataDto? = null
)

data class StreamModeratorDto(
    @SerializedName("id") val id: Int,
    @SerializedName("username") val username: String = ""
)

data class StreamToggleScreenResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("screen_sharing") val screenSharing: Boolean = false,
    @SerializedName("stream") val stream: LiveStreamInfo? = null
)

data class StreamAssignModRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("username") val username: String
)

data class StreamKickUserRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("target_user_id") val targetUserId: Int,
    @SerializedName("kind") val kind: String = "mute"
)

data class StreamDeleteCommentRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("comment_id") val commentId: Int
)

data class StreamSaveVodRequest(
    @SerializedName("stream_id") val streamId: Int,
    @SerializedName("caption") val caption: String? = null
)

data class StreamSaveVodResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("post_id") val postId: Int = 0,
    @SerializedName("vod_video_path") val vodVideoPath: String? = null,
    @SerializedName("message") val message: String? = null
)

data class AnalyticsDayDto(
    @SerializedName("date") val date: String = "",
    @SerializedName("label") val label: String = "",
    @SerializedName("posts") val posts: Int = 0,
    @SerializedName("views") val views: Int = 0,
    @SerializedName("likes") val likes: Int = 0
)

data class AnalyticsRevenueDto(
    @SerializedName("total_uzs") val totalUzs: Long = 0,
    @SerializedName("donations_uzs") val donationsUzs: Long = 0,
    @SerializedName("paid_posts_uzs") val paidPostsUzs: Long = 0,
    @SerializedName("market_uzs") val marketUzs: Long = 0,
    @SerializedName("events_uzs") val eventsUzs: Long = 0,
    @SerializedName("vip_count") val vipCount: Int = 0
)

data class AnalyticsSupporterDto(
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("total_uzs") val totalUzs: Long = 0
)

data class ExportArchiveDto(
    @SerializedName("exported_at") val exportedAt: String = "",
    @SerializedName("profile") val profile: Map<String, Any?> = emptyMap(),
    @SerializedName("posts") val posts: List<Map<String, Any?>> = emptyList(),
    @SerializedName("comments") val comments: List<Map<String, Any?>> = emptyList(),
    @SerializedName("bookmarks") val bookmarks: List<Map<String, Any?>> = emptyList(),
    @SerializedName("sessions") val sessions: List<Map<String, Any?>> = emptyList()
)

data class ExportDataResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("export") val export: ExportArchiveDto? = null
)

data class MarketItemDto(
    @SerializedName("id") val id: Int,
    @SerializedName("seller_id") val sellerId: Int = 0,
    @SerializedName("seller_username") val sellerUsername: String = "",
    @SerializedName("seller_avatar") val sellerAvatar: String? = null,
    @SerializedName("title") val title: String = "",
    @SerializedName("description") val description: String = "",
    @SerializedName("category") val category: String = "Umumiy",
    @SerializedName("item_type") val itemType: String = "physical",
    @SerializedName("price_uzs") val priceUzs: Long = 0,
    @SerializedName("price_coins") val priceCoins: Int = 0,
    @SerializedName("image_path") val imagePath: String? = null,
    @SerializedName("digital_file_path") val digitalFilePath: String? = null,
    @SerializedName("digital_file_name") val digitalFileName: String? = null,
    @SerializedName("stock_count") val stockCount: Int = 1,
    @SerializedName("sales_count") val salesCount: Int = 0,
    @SerializedName("rating_avg") val ratingAvg: Float = 0f,
    @SerializedName("rating_count") val ratingCount: Int = 0,
    @SerializedName("status") val status: String = "active",
    @SerializedName("is_mine") val isMine: Boolean = false,
    @SerializedName("is_purchased") val isPurchased: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class MarketOrderDto(
    @SerializedName("id") val id: Int,
    @SerializedName("item_id") val itemId: Int = 0,
    @SerializedName("item_title") val itemTitle: String = "",
    @SerializedName("item_type") val itemType: String = "physical",
    @SerializedName("buyer_id") val buyerId: Int = 0,
    @SerializedName("buyer_username") val buyerUsername: String = "",
    @SerializedName("seller_id") val sellerId: Int = 0,
    @SerializedName("seller_username") val sellerUsername: String = "",
    @SerializedName("currency") val currency: String = "uzs",
    @SerializedName("amount") val amount: Long = 0,
    @SerializedName("promo_code") val promoCode: String? = null,
    @SerializedName("discount_amount") val discountAmount: Long = 0,
    @SerializedName("my_rating") val myRating: Int? = null,
    @SerializedName("my_review") val myReview: String? = null,
    @SerializedName("status") val status: String = "escrow",
    @SerializedName("buyer_note") val buyerNote: String? = null,
    @SerializedName("digital_file_path") val digitalFilePath: String? = null,
    @SerializedName("digital_file_name") val digitalFileName: String? = null,
    @SerializedName("is_buyer") val isBuyer: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class MarketListResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("items") val items: List<MarketItemDto> = emptyList(),
    @SerializedName("orders") val orders: List<MarketOrderDto> = emptyList(),
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long = 0,
    @SerializedName("coins_balance") val coinsBalance: Int = 0
)

data class MarketActionRequest(
    @SerializedName("sub_action") val subAction: String,
    @SerializedName("item_id") val itemId: Int? = null,
    @SerializedName("order_id") val orderId: Int? = null,
    @SerializedName("currency") val currency: String? = null,
    @SerializedName("buyer_note") val buyerNote: String? = null,
    @SerializedName("promo_code") val promoCode: String? = null,
    @SerializedName("rating") val rating: Int? = null,
    @SerializedName("comment") val comment: String? = null
)

data class MarketActionResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("item_id") val itemId: Int? = null,
    @SerializedName("order_id") val orderId: Int? = null,
    @SerializedName("event_id") val eventId: Int? = null,
    @SerializedName("job_id") val jobId: Int? = null,
    @SerializedName("final_amount") val finalAmount: Long? = null,
    @SerializedName("discount_amount") val discountAmount: Long? = null,
    @SerializedName("promo_code") val promoCode: String? = null,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long? = null,
    @SerializedName("coins_balance") val coinsBalance: Int? = null,
    @SerializedName("message") val message: String? = null
)

data class EventTicketDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("ticket_code") val ticketCode: String = "",
    @SerializedName("rsvp_status") val rsvpStatus: String = "going",
    @SerializedName("currency") val currency: String = "free",
    @SerializedName("paid_amount") val paidAmount: Long = 0,
    @SerializedName("checked_in_at") val checkedInAt: String? = null
)

data class EventDto(
    @SerializedName("id") val id: Int,
    @SerializedName("organizer_id") val organizerId: Int = 0,
    @SerializedName("organizer_username") val organizerUsername: String = "",
    @SerializedName("organizer_avatar") val organizerAvatar: String? = null,
    @SerializedName("title") val title: String = "",
    @SerializedName("description") val description: String = "",
    @SerializedName("event_type") val eventType: String = "offline",
    @SerializedName("location_text") val locationText: String = "",
    @SerializedName("starts_at") val startsAt: String = "",
    @SerializedName("capacity") val capacity: Int = 0,
    @SerializedName("price_uzs") val priceUzs: Long = 0,
    @SerializedName("price_coins") val priceCoins: Int = 0,
    @SerializedName("cover_path") val coverPath: String? = null,
    @SerializedName("status") val status: String = "upcoming",
    @SerializedName("going_count") val goingCount: Int = 0,
    @SerializedName("interested_count") val interestedCount: Int = 0,
    @SerializedName("is_organizer") val isOrganizer: Boolean = false,
    @SerializedName("my_ticket") val myTicket: EventTicketDto? = null
)

data class EventAttendeeDto(
    @SerializedName("ticket_code") val ticketCode: String = "",
    @SerializedName("rsvp_status") val rsvpStatus: String = "",
    @SerializedName("paid_amount") val paidAmount: Long = 0,
    @SerializedName("currency") val currency: String = "free",
    @SerializedName("checked_in_at") val checkedInAt: String? = null,
    @SerializedName("username") val username: String = ""
)

data class EventsListResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("events") val events: List<EventDto> = emptyList(),
    @SerializedName("attendees") val attendees: List<EventAttendeeDto> = emptyList()
)

data class EventActionRequest(
    @SerializedName("sub_action") val subAction: String,
    @SerializedName("event_id") val eventId: Int,
    @SerializedName("rsvp_status") val rsvpStatus: String? = null,
    @SerializedName("currency") val currency: String? = null,
    @SerializedName("ticket_code") val ticketCode: String? = null
)

data class EventRsvpResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("ticket") val ticket: EventTicketDto? = null,
    @SerializedName("wallet_balance_uzs") val walletBalanceUzs: Long? = null,
    @SerializedName("coins_balance") val coinsBalance: Int? = null,
    @SerializedName("message") val message: String? = null
)

data class JobListingDto(
    @SerializedName("id") val id: Int,
    @SerializedName("author_id") val authorId: Int = 0,
    @SerializedName("author_username") val authorUsername: String = "",
    @SerializedName("author_avatar") val authorAvatar: String? = null,
    @SerializedName("listing_type") val listingType: String = "vacancy",
    @SerializedName("title") val title: String = "",
    @SerializedName("company_name") val companyName: String = "",
    @SerializedName("description") val description: String = "",
    @SerializedName("budget_text") val budgetText: String = "",
    @SerializedName("location_text") val locationText: String = "",
    @SerializedName("remote_allowed") val remoteAllowed: Boolean = true,
    @SerializedName("status") val status: String = "open",
    @SerializedName("applications_count") val applicationsCount: Int = 0,
    @SerializedName("has_applied") val hasApplied: Boolean = false,
    @SerializedName("my_app_status") val myAppStatus: String? = null,
    @SerializedName("is_mine") val isMine: Boolean = false,
    @SerializedName("created_at") val createdAt: String = ""
)

data class JobApplicationDto(
    @SerializedName("id") val id: Int,
    @SerializedName("job_id") val jobId: Int = 0,
    @SerializedName("applicant_id") val applicantId: Int = 0,
    @SerializedName("applicant_username") val applicantUsername: String = "",
    @SerializedName("cover_note") val coverNote: String = "",
    @SerializedName("portfolio_url") val portfolioUrl: String? = null,
    @SerializedName("cv_path") val cvPath: String? = null,
    @SerializedName("cv_name") val cvName: String? = null,
    @SerializedName("status") val status: String = "pending",
    @SerializedName("created_at") val createdAt: String = ""
)

data class JobsListResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("jobs") val jobs: List<JobListingDto> = emptyList(),
    @SerializedName("applications") val applications: List<JobApplicationDto> = emptyList()
)

data class JobActionRequest(
    @SerializedName("sub_action") val subAction: String,
    @SerializedName("job_id") val jobId: Int? = null,
    @SerializedName("application_id") val applicationId: Int? = null,
    @SerializedName("listing_type") val listingType: String? = null,
    @SerializedName("title") val title: String? = null,
    @SerializedName("company_name") val companyName: String? = null,
    @SerializedName("description") val description: String? = null,
    @SerializedName("budget_text") val budgetText: String? = null,
    @SerializedName("location_text") val locationText: String? = null,
    @SerializedName("remote_allowed") val remoteAllowed: Int? = null,
    @SerializedName("status") val status: String? = null
)

data class FollowListResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("type") val type: String = "followers",
    @SerializedName("users") val users: List<UserSearchItem> = emptyList()
)

// --- v57: Referral, Coupons & Verification ---
data class ReferralInfoDto(
    @SerializedName("code") val code: String = "",
    @SerializedName("invited_count") val invitedCount: Int = 0,
    @SerializedName("inviter_bonus") val inviterBonus: Int = 30,
    @SerializedName("friend_bonus") val friendBonus: Int = 20,
    @SerializedName("earned_coins_est") val earnedCoinsEst: Int = 0
)

data class ReferralResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("coins_balance") val coinsBalance: Int = 0,
    @SerializedName("streak_days") val streakDays: Int = 0,
    @SerializedName("karma_points") val karmaPoints: Int = 0,
    @SerializedName("referral") val referral: ReferralInfoDto? = null
)

data class DiscountCouponDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("code") val code: String = "",
    @SerializedName("target_type") val targetType: String = "all",
    @SerializedName("discount_percent") val discountPercent: Int = 10,
    @SerializedName("max_uses") val maxUses: Int = 0,
    @SerializedName("used_count") val usedCount: Int = 0,
    @SerializedName("is_active") val isActive: Boolean = true
)

data class CouponsListResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("coupons") val coupons: List<DiscountCouponDto> = emptyList()
)

data class CouponActionRequest(
    @SerializedName("sub_action") val subAction: String = "create",
    @SerializedName("coupon_id") val couponId: Int? = null,
    @SerializedName("code") val code: String? = null,
    @SerializedName("target_type") val targetType: String? = "all",
    @SerializedName("discount_percent") val discountPercent: Int? = 15,
    @SerializedName("max_uses") val maxUses: Int? = 0
)

data class VerificationRequestBody(
    @SerializedName("full_name") val fullName: String,
    @SerializedName("category") val category: String = "Creator",
    @SerializedName("reason") val reason: String,
    @SerializedName("social_link") val socialLink: String? = null
)

data class VerificationRequestDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("full_name") val fullName: String = "",
    @SerializedName("category") val category: String = "Creator",
    @SerializedName("reason") val reason: String = "",
    @SerializedName("social_link") val socialLink: String? = null,
    @SerializedName("status") val status: String = "pending",
    @SerializedName("followers_count") val followersCount: Int = 0
)

data class AdminVerificationListResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("pending_count") val pendingCount: Int = 0,
    @SerializedName("requests") val requests: List<VerificationRequestDto> = emptyList()
)

data class AdminReviewVerificationRequest(
    @SerializedName("request_id") val requestId: Int,
    @SerializedName("decision") val decision: String,
    @SerializedName("admin_note") val adminNote: String? = null
)

// --- Bildirishnoma Sozlamalari, Chat Mute, Guruh Admini ---
data class NotificationPrefsDto(
    @SerializedName("likes") val likes: Boolean = true,
    @SerializedName("comments") val comments: Boolean = true,
    @SerializedName("follows") val follows: Boolean = true,
    @SerializedName("messages") val messages: Boolean = true,
    @SerializedName("live") val live: Boolean = true,
    @SerializedName("market") val market: Boolean = true,
    @SerializedName("dnd") val dnd: Boolean = false
)

data class NotificationPrefsResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("prefs") val prefs: NotificationPrefsDto = NotificationPrefsDto(),
    @SerializedName("muted_chats") val mutedChats: Int = 0,
    @SerializedName("muted_groups") val mutedGroups: Int = 0,
    @SerializedName("message") val message: String? = null
)

data class MuteConversationRequest(
    @SerializedName("partner_id") val partnerId: Int
)

data class MuteResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("is_muted") val isMuted: Boolean = false,
    @SerializedName("message") val message: String? = null
)

data class GroupJoinInviteRequest(
    @SerializedName("invite_token") val inviteToken: String
)

data class GroupJoinInviteResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("group_id") val groupId: Int = 0,
    @SerializedName("name") val name: String = "",
    @SerializedName("kind") val kind: String = "group",
    @SerializedName("message") val message: String? = null
)

data class GroupMemberDto(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("avatar_path") val avatarPath: String? = null,
    @SerializedName("email_verified") val emailVerified: Boolean = false,
    @SerializedName("role") val role: String = "member",
    @SerializedName("muted_until") val mutedUntil: String? = null,
    @SerializedName("joined_at") val joinedAt: String = ""
)

data class GroupMembersResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("is_owner") val isOwner: Boolean = false,
    @SerializedName("is_admin") val isAdmin: Boolean = false,
    @SerializedName("invite_token") val inviteToken: String? = null,
    @SerializedName("pending_requests_count") val pendingRequestsCount: Int = 0,
    @SerializedName("bans_count") val bansCount: Int = 0,
    @SerializedName("group") val group: GroupInfo? = null,
    @SerializedName("members") val members: List<GroupMemberDto> = emptyList()
)

data class GroupManageMemberRequest(
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("target_user_id") val targetUserId: Int,
    @SerializedName("operation") val operation: String,
    @SerializedName("duration_minutes") val durationMinutes: Int? = null,
    @SerializedName("reason") val reason: String? = null
)

data class GroupUpdateInfoRequest(
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("name") val name: String,
    @SerializedName("description") val description: String = "",
    @SerializedName("kind") val kind: String? = null,
    @SerializedName("is_private") val isPrivate: Boolean? = null,
    @SerializedName("slow_mode_sec") val slowModeSec: Int? = null,
    @SerializedName("rules_text") val rulesText: String? = null,
    @SerializedName("banned_words") val bannedWords: String? = null
)

data class GroupRegenerateInviteResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("invite_token") val inviteToken: String = "",
    @SerializedName("message") val message: String? = null
)

data class GroupPollCreateRequest(
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("poll_question") val pollQuestion: String,
    @SerializedName("poll_options") val pollOptions: List<String>
)

data class GroupVotePollRequest(
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("option_idx") val optionIdx: Int
)

data class GroupVotePollResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("poll") val poll: GroupPollDto? = null
)

data class GroupDeleteMessageRequest(
    @SerializedName("message_id") val messageId: Int
)

data class AdminGroupMessageDto(
    @SerializedName("id") val id: Int,
    @SerializedName("sender_id") val senderId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("content") val content: String = "",
    @SerializedName("file_name") val fileName: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class AdminGroupMessagesResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("messages") val messages: List<AdminGroupMessageDto> = emptyList()
)

data class AdminCreateOfficialGroupRequest(
    @SerializedName("name") val name: String,
    @SerializedName("description") val description: String = "",
    @SerializedName("kind") val kind: String = "channel"
)

data class GroupJoinRequestDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("note") val note: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class GroupJoinRequestsResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("requests") val requests: List<GroupJoinRequestDto> = emptyList()
)

data class GroupReviewJoinRequest(
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("user_id") val userId: Int,
    @SerializedName("decision") val decision: String
)

data class GroupBanDto(
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("reason") val reason: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class GroupBansResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("bans") val bans: List<GroupBanDto> = emptyList()
)

data class GroupStatsDto(
    @SerializedName("members_count") val membersCount: Int = 0,
    @SerializedName("admins_count") val adminsCount: Int = 0,
    @SerializedName("bans_count") val bansCount: Int = 0,
    @SerializedName("pending_requests_count") val pendingRequestsCount: Int = 0,
    @SerializedName("messages_count") val messagesCount: Int = 0,
    @SerializedName("messages_7d") val messages7d: Int = 0,
    @SerializedName("total_views") val totalViews: Int = 0,
    @SerializedName("polls_count") val pollsCount: Int = 0
)

data class GroupTopMemberDto(
    @SerializedName("user_id") val userId: Int = 0,
    @SerializedName("username") val username: String = "",
    @SerializedName("msg_count") val msgCount: Int = 0
)

data class GroupLogDto(
    @SerializedName("id") val id: Int = 0,
    @SerializedName("action_type") val actionType: String = "",
    @SerializedName("actor_username") val actorUsername: String = "",
    @SerializedName("target_username") val targetUsername: String? = null,
    @SerializedName("details") val details: String? = null,
    @SerializedName("created_at") val createdAt: String = ""
)

data class GroupStatsResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("stats") val stats: GroupStatsDto = GroupStatsDto(),
    @SerializedName("top_members") val topMembers: List<GroupTopMemberDto> = emptyList(),
    @SerializedName("logs") val logs: List<GroupLogDto> = emptyList()
)

data class GroupAddMemberRequest(
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("username") val username: String
)

data class GroupEditMessageRequest(
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("content") val content: String
)

data class GroupReactRequest(
    @SerializedName("message_id") val messageId: Int,
    @SerializedName("emoji") val emoji: String
)

data class GroupReactResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("reactions") val reactions: List<GroupReactionDto> = emptyList(),
    @SerializedName("my_reaction") val myReaction: String? = null
)

data class AdminGroupOverviewResponse(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("group") val group: GroupInfo? = null,
    @SerializedName("members") val members: List<GroupMemberDto> = emptyList(),
    @SerializedName("bans") val bans: List<GroupBanDto> = emptyList(),
    @SerializedName("logs") val logs: List<GroupLogDto> = emptyList(),
    @SerializedName("messages") val messages: List<AdminGroupMessageDto> = emptyList()
)

data class AdminUpdateGroupSettingsRequest(
    @SerializedName("group_id") val groupId: Int,
    @SerializedName("name") val name: String,
    @SerializedName("description") val description: String = "",
    @SerializedName("kind") val kind: String = "group",
    @SerializedName("is_verified") val isVerified: Boolean = false,
    @SerializedName("is_frozen") val isFrozen: Boolean = false,
    @SerializedName("is_private") val isPrivate: Boolean = false,
    @SerializedName("slow_mode_sec") val slowModeSec: Int = 0,
    @SerializedName("banned_words") val bannedWords: String = "",
    @SerializedName("transfer_owner_username") val transferOwnerUsername: String = ""
)
