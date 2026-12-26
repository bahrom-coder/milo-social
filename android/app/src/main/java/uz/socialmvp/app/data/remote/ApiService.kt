package uz.socialmvp.app.data.remote

import okhttp3.MultipartBody
import okhttp3.RequestBody
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.Multipart
import retrofit2.http.POST
import retrofit2.http.Part
import retrofit2.http.Query
import uz.socialmvp.app.data.model.*

interface ApiService {

    // --- Auth & Email Verification / Password Reset ---
    @GET("api/auth.php")
    suspend fun getAuthConfig(
        @Query("action") action: String = "config"
    ): AuthConfigResponse

    @POST("api/auth.php")
    suspend fun register(
        @Query("action") action: String = "register",
        @Body request: RegisterRequest
    ): AuthResponse

    @POST("api/auth.php")
    suspend fun sendSmsCode(
        @Query("action") action: String = "send_sms_code",
        @Body request: SendSmsCodeRequest
    ): SendSmsCodeResponse

    @POST("api/auth.php")
    suspend fun registerPhone(
        @Query("action") action: String = "register_phone",
        @Body request: RegisterPhoneRequest
    ): AuthResponse

    @POST("api/auth.php")
    suspend fun loginSms(
        @Query("action") action: String = "login_sms",
        @Body request: LoginSmsRequest
    ): AuthResponse

    @POST("api/auth.php")
    suspend fun verifyPhone(
        @Query("action") action: String = "verify_phone",
        @Body request: VerifyPhoneRequest
    ): BaseResponse

    @POST("api/auth.php")
    suspend fun login(
        @Query("action") action: String = "login",
        @Body request: LoginRequest
    ): AuthResponse

    @POST("api/auth.php")
    suspend fun logout(
        @Query("action") action: String = "logout"
    ): AuthResponse

    @GET("api/auth.php")
    suspend fun getMe(
        @Query("action") action: String = "me"
    ): MeResponse

    @POST("api/auth.php")
    suspend fun forgotPassword(
        @Query("action") action: String = "forgot_password",
        @Body request: ForgotPasswordRequest
    ): CodeMessageResponse

    @POST("api/auth.php")
    suspend fun resetPassword(
        @Query("action") action: String = "reset_password",
        @Body request: ResetPasswordRequest
    ): BaseResponse

    @POST("api/auth.php")
    suspend fun sendVerification(
        @Query("action") action: String = "send_verification"
    ): CodeMessageResponse

    @POST("api/auth.php")
    suspend fun verifyEmail(
        @Query("action") action: String = "verify_email",
        @Body request: VerifyEmailRequest
    ): BaseResponse

    @POST("api/auth.php")
    suspend fun verify2fa(
        @Query("action") action: String = "verify_2fa",
        @Body request: Verify2faRequest
    ): AuthResponse

    @POST("api/auth.php")
    suspend fun submitVerificationRequest(
        @Query("action") action: String = "verification_request",
        @Body request: VerificationRequestBody
    ): BaseResponse

    @POST("api/auth.php")
    suspend fun toggle2fa(
        @Query("action") action: String = "toggle_2fa"
    ): Toggle2faResponse

    @POST("api/auth.php")
    suspend fun togglePrivate(
        @Query("action") action: String = "toggle_private"
    ): TogglePrivateResponse

    @GET("api/auth.php")
    suspend fun getSessions(
        @Query("action") action: String = "sessions"
    ): SessionsResponse

    @POST("api/auth.php")
    suspend fun revokeSession(
        @Query("action") action: String = "revoke_session",
        @Body request: RevokeSessionRequest
    ): BaseResponse

    // --- Posts, Reposts & Bookmarks ---
    @GET("api/posts.php")
    suspend fun getPosts(
        @Query("feed") feed: String = "all",
        @Query("tag") tag: String? = null,
        @Query("community_id") communityId: Int? = null,
        @Query("limit") limit: Int = 10,
        @Query("offset") offset: Int = 0
    ): PostsResponse

    @GET("api/posts.php")
    suspend fun getSinglePost(
        @Query("id") postId: Int
    ): SinglePostResponse

    @Multipart
    @POST("api/posts.php")
    suspend fun createPost(
        @Part("content") content: RequestBody,
        @Part("community_id") communityId: RequestBody? = null,
        @Part("status") status: RequestBody? = null,
        @Part("scheduled_at") scheduledAt: RequestBody? = null,
        @Part("expires_in_minutes") expiresInMinutes: RequestBody? = null,
        @Part("max_views") maxViews: RequestBody? = null,
        @Part("poll_question") pollQuestion: RequestBody? = null,
        @Part("poll_options") pollOptions: RequestBody? = null,
        @Part("thread_parts") threadParts: RequestBody? = null,
        @Part("debate_topic") debateTopic: RequestBody? = null,
        @Part("debate_side_a") debateSideA: RequestBody? = null,
        @Part("debate_side_b") debateSideB: RequestBody? = null,
        @Part("unlock_question") unlockQuestion: RequestBody? = null,
        @Part("unlock_answer") unlockAnswer: RequestBody? = null,
        @Part("unlock_secret_text") unlockSecretText: RequestBody? = null,
        @Part("price_uzs") priceUzs: RequestBody? = null,
        @Part("teaser_text") teaserText: RequestBody? = null,
        @Part("goal_title") goalTitle: RequestBody? = null,
        @Part("goal_target_uzs") goalTargetUzs: RequestBody? = null,
        @Part("visibility") visibility: RequestBody? = null,
        @Part("quiz_question") quizQuestion: RequestBody? = null,
        @Part("quiz_options") quizOptions: RequestBody? = null,
        @Part("quiz_answer_idx") quizAnswerIdx: RequestBody? = null,
        @Part("quiz_reward_coins") quizRewardCoins: RequestBody? = null,
        @Part("remix_of_id") remixOfId: RequestBody? = null,
        @Part("remix_mode") remixMode: RequestBody? = null,
        @Part images: List<MultipartBody.Part> = emptyList(),
        @Part video: MultipartBody.Part? = null,
        @Part audio: MultipartBody.Part? = null
    ): SinglePostResponse

    @POST("api/posts.php")
    suspend fun unlockPost(
        @Query("action") action: String = "unlock",
        @Body request: UnlockPostRequest
    ): UnlockPostResponse

    @POST("api/posts.php")
    suspend fun voteDebate(
        @Query("action") action: String = "debate_vote",
        @Body request: DebateVoteRequest
    ): DebateVoteResponse

    @POST("api/posts.php")
    suspend fun pinPost(
        @Query("action") action: String = "pin",
        @Body request: PostIdRequest
    ): PinPostResponse

    @POST("api/posts.php")
    suspend fun trackViews(
        @Query("action") action: String = "view",
        @Body request: PostViewsRequest
    ): BaseResponse

    @POST("api/posts.php")
    suspend fun publishDraft(
        @Query("action") action: String = "publish_draft",
        @Body request: PostIdRequest
    ): SinglePostResponse

    @POST("api/posts.php")
    suspend fun votePoll(
        @Query("action") action: String = "vote_poll",
        @Body request: VotePollRequest
    ): VotePollResponse

    @POST("api/posts.php")
    suspend fun repost(
        @Body request: RepostRequest
    ): SinglePostResponse

    @POST("api/posts.php")
    suspend fun updatePost(
        @Query("action") action: String = "update",
        @Body request: UpdatePostRequest
    ): SinglePostResponse

    @POST("api/posts.php")
    suspend fun deletePost(
        @Query("action") action: String = "delete",
        @Body request: DeletePostRequest
    ): DeletePostResponse

    @POST("api/bookmarks.php")
    suspend fun toggleBookmark(
        @Body request: BookmarkRequest
    ): BookmarkResponse

    // --- Likes ---
    @POST("api/like.php")
    suspend fun toggleLike(
        @Body request: LikeRequest
    ): LikeResponse

    // --- Comments ---
    @GET("api/comments.php")
    suspend fun getComments(
        @Query("post_id") postId: Int
    ): CommentsResponse

    @POST("api/comments.php")
    suspend fun addComment(
        @Body request: CreateCommentRequest
    ): CreateCommentResponse

    @POST("api/comments.php")
    suspend fun updateComment(
        @Query("action") action: String = "update",
        @Body request: UpdateCommentRequest
    ): SingleCommentResponse

    @POST("api/comments.php")
    suspend fun deleteComment(
        @Query("action") action: String = "delete",
        @Body request: DeleteCommentRequest
    ): DeleteCommentResponse

    // --- Profile, Follow, Block & Reports ---
    @GET("api/profile.php")
    suspend fun getProfile(
        @Query("user_id") userId: Int? = null,
        @Query("username") username: String? = null,
        @Query("tab") tab: String = "posts",
        @Query("collection") collection: String? = null,
        @Query("limit") limit: Int = 10,
        @Query("offset") offset: Int = 0
    ): ProfileResponse

    @Multipart
    @POST("api/profile.php")
    suspend fun updateProfile(
        @Query("action") action: String = "update",
        @Part("bio") bio: RequestBody,
        @Part("remove_avatar") removeAvatar: RequestBody,
        @Part avatar: MultipartBody.Part? = null,
        @Part("remove_cover") removeCover: RequestBody? = null,
        @Part cover: MultipartBody.Part? = null
    ): UpdateProfileResponse

    @POST("api/follow.php")
    suspend fun toggleFollow(
        @Body request: FollowRequest
    ): FollowResponse

    @GET("api/follow.php")
    suspend fun getFollowRequests(
        @Query("action") action: String = "requests"
    ): FollowRequestsResponse

    @GET("api/follow.php")
    suspend fun getFollowList(
        @Query("user_id") userId: Int,
        @Query("type") type: String = "followers"
    ): FollowListResponse

    @POST("api/follow.php")
    suspend fun respondFollowRequest(
        @Query("action") action: String = "respond_request",
        @Body request: RespondFollowRequest
    ): BaseResponse

    @POST("api/reports.php")
    suspend fun submitReport(
        @Body request: ReportRequest
    ): BaseResponse

    @POST("api/reports.php")
    suspend fun toggleBlock(
        @Query("action") action: String = "block",
        @Body request: BlockRequest
    ): BlockResponse

    // --- Search ---
    @GET("api/search.php")
    suspend fun search(
        @Query("q") query: String,
        @Query("type") type: String = "all",
        @Query("limit") limit: Int = 15
    ): SearchResponse

    // --- Direct Messages ---
    @GET("api/messages.php")
    suspend fun getConversations(
        @Query("folder") folder: String = "all"
    ): ConversationsResponse

    @GET("api/messages.php")
    suspend fun getChatThread(
        @Query("user_id") userId: Int,
        @Query("after_id") afterId: Int = 0
    ): ThreadResponse

    @Multipart
    @POST("api/messages.php")
    suspend fun sendMessage(
        @Part("receiver_id") receiverId: RequestBody,
        @Part("content") content: RequestBody,
        @Part("reply_to_id") replyToId: RequestBody? = null,
        @Part("sticker_code") stickerCode: RequestBody? = null,
        @Part("ttl_seconds") ttlSeconds: RequestBody? = null,
        @Part("is_view_once") isViewOnce: RequestBody? = null,
        @Part image: MultipartBody.Part? = null,
        @Part audio: MultipartBody.Part? = null,
        @Part videoNote: MultipartBody.Part? = null,
        @Part document: MultipartBody.Part? = null
    ): SendMessageResponse

    @POST("api/messages.php")
    suspend fun editMessage(
        @Query("action") action: String = "edit",
        @Body request: EditMessageRequest
    ): SendMessageResponse

    @POST("api/messages.php")
    suspend fun deleteMessage(
        @Query("action") action: String = "delete",
        @Body request: DeleteMessageRequest
    ): BaseResponse

    @POST("api/messages.php")
    suspend fun setTyping(
        @Query("action") action: String = "typing",
        @Body request: TypingRequest
    ): BaseResponse

    @POST("api/messages.php")
    suspend fun reactMessage(
        @Query("action") action: String = "react",
        @Body request: ReactMessageRequest
    ): ReactMessageResponse

    @POST("api/messages.php")
    suspend fun muteConversation(
        @Query("action") action: String = "mute",
        @Body request: MuteConversationRequest
    ): MuteResponse

    // --- Notifications & FCM ---
    @GET("api/notifications.php")
    suspend fun getNotifications(
        @Query("limit") limit: Int = 20,
        @Query("offset") offset: Int = 0
    ): NotificationsResponse

    @GET("api/notifications.php")
    suspend fun getNotificationPrefs(
        @Query("action") action: String = "preferences"
    ): NotificationPrefsResponse

    @POST("api/notifications.php")
    suspend fun saveNotificationPrefs(
        @Query("action") action: String = "preferences",
        @Body request: NotificationPrefsDto
    ): NotificationPrefsResponse

    @POST("api/notifications.php")
    suspend fun markNotificationsRead(
        @Query("action") action: String = "read",
        @Body request: MarkReadRequest = MarkReadRequest()
    ): MarkReadResponse

    @POST("api/notifications.php")
    suspend fun registerFcm(
        @Query("action") action: String = "register_fcm",
        @Body request: RegisterFcmRequest
    ): BaseResponse

    // --- WebRTC Calls & Livestream ---
    @POST("api/rtc.php")
    suspend fun startCall(
        @Query("action") action: String = "call_start",
        @Body request: CallStartRequest
    ): CallStartResponse

    @POST("api/rtc.php")
    suspend fun updateCallStatus(
        @Query("action") action: String = "call_status",
        @Body request: CallStatusRequest
    ): BaseResponse

    @GET("api/rtc.php")
    suspend fun getIncomingCalls(
        @Query("action") action: String = "incoming_calls"
    ): IncomingCallsResponse

    @GET("api/rtc.php")
    suspend fun pollCall(
        @Query("action") action: String = "call_poll",
        @Query("call_id") callId: Int,
        @Query("after_id") afterId: Long
    ): CallPollResponse

    @GET("api/rtc.php")
    suspend fun getStreams(
        @Query("action") action: String = "streams"
    ): StreamsResponse

    @POST("api/rtc.php")
    suspend fun startStream(
        @Query("action") action: String = "stream_start",
        @Body request: StreamStartRequest
    ): StreamStartResponse

    @POST("api/rtc.php")
    suspend fun endStream(
        @Query("action") action: String = "stream_end",
        @Body request: StreamIdRequest
    ): BaseResponse

    @POST("api/rtc.php")
    suspend fun joinStream(
        @Query("action") action: String = "stream_join",
        @Body request: StreamIdRequest
    ): StreamStartResponse

    @POST("api/rtc.php")
    suspend fun leaveStream(
        @Query("action") action: String = "stream_leave",
        @Body request: StreamIdRequest
    ): BaseResponse

    @POST("api/rtc.php")
    suspend fun joinPvpStream(
        @Query("action") action: String = "stream_join_pvp",
        @Body request: StreamIdRequest
    ): StreamStartResponse

    @POST("api/rtc.php")
    suspend fun leavePvpStream(
        @Query("action") action: String = "stream_leave_pvp",
        @Body request: StreamIdRequest
    ): BaseResponse

    @POST("api/rtc.php")
    suspend fun rematchPvpStream(
        @Query("action") action: String = "stream_rematch_pvp",
        @Body request: StreamIdRequest
    ): StreamStartResponse

    @POST("api/rtc.php")
    suspend fun votePvpStream(
        @Query("action") action: String = "stream_pvp_vote",
        @Body request: StreamPvpVoteRequest
    ): StreamStartResponse

    @GET("api/rtc.php")
    suspend fun pollStream(
        @Query("action") action: String = "stream_poll",
        @Query("stream_id") streamId: Int,
        @Query("after_id") afterId: Long,
        @Query("after_comment_id") afterCommentId: Int,
        @Query("after_gift_id") afterGiftId: Long = 0
    ): StreamPollResponse

    @POST("api/rtc.php")
    suspend fun postStreamComment(
        @Query("action") action: String = "stream_comment",
        @Body request: StreamCommentRequest
    ): StreamCommentResponse

    @POST("api/rtc.php")
    suspend fun sendRtcSignal(
        @Query("action") action: String = "signal",
        @Body request: RtcSignalRequest
    ): BaseResponse

    // --- v5.0: Stories, Discover, Groups/Channels ---
    @GET("api/stories.php")
    suspend fun getStories(): StoriesResponse

    @Multipart
    @POST("api/stories.php")
    suspend fun createStory(
        @Part("text_content") textContent: RequestBody,
        @Part("bg_color") bgColor: RequestBody,
        @Part image: MultipartBody.Part? = null
    ): CreateStoryResponse

    @POST("api/stories.php")
    suspend fun viewStory(
        @Query("action") action: String = "view",
        @Body request: StoryIdRequest
    ): BaseResponse

    @POST("api/stories.php")
    suspend fun deleteStory(
        @Query("action") action: String = "delete",
        @Body request: StoryIdRequest
    ): BaseResponse

    @GET("api/stories.php")
    suspend fun getStoryViewers(
        @Query("action") action: String = "viewers",
        @Query("story_id") storyId: Int
    ): StoryViewersResponse

    @POST("api/stories.php")
    suspend fun reactStory(
        @Query("action") action: String = "react",
        @Body request: StoryReactRequest
    ): StoryReactResponse

    @POST("api/stories.php")
    suspend fun replyStory(
        @Query("action") action: String = "reply",
        @Body request: StoryReplyRequest
    ): BaseResponse

    @GET("api/discover.php")
    suspend fun getDiscover(): DiscoverResponse

    @GET("api/groups.php")
    suspend fun getGroups(): GroupsResponse

    @GET("api/groups.php")
    suspend fun getGroupThread(
        @Query("group_id") groupId: Int,
        @Query("after_id") afterId: Int = 0
    ): GroupThreadResponse

    @POST("api/groups.php")
    suspend fun createGroup(
        @Query("action") action: String = "create",
        @Body request: GroupCreateRequest
    ): GroupCreateResponse

    @POST("api/groups.php")
    suspend fun toggleJoinGroup(
        @Query("action") action: String = "join",
        @Body request: GroupIdRequest
    ): GroupJoinResponse

    @Multipart
    @POST("api/groups.php")
    suspend fun sendGroupMessage(
        @Part("group_id") groupId: RequestBody,
        @Part("content") content: RequestBody,
        @Part image: MultipartBody.Part? = null,
        @Part audio: MultipartBody.Part? = null
    ): GroupSendMessageResponse

    @POST("api/groups.php")
    suspend fun joinGroupByInvite(
        @Query("action") action: String = "join_by_invite",
        @Body request: GroupJoinInviteRequest
    ): GroupJoinInviteResponse

    @GET("api/groups.php")
    suspend fun getGroupMembers(
        @Query("action") action: String = "members",
        @Query("group_id") groupId: Int
    ): GroupMembersResponse

    @POST("api/groups.php")
    suspend fun manageGroupMember(
        @Query("action") action: String = "manage_member",
        @Body request: GroupManageMemberRequest
    ): BaseResponse

    @POST("api/groups.php")
    suspend fun updateGroupInfo(
        @Query("action") action: String = "update_info",
        @Body request: GroupUpdateInfoRequest
    ): BaseResponse

    @POST("api/groups.php")
    suspend fun regenerateGroupInvite(
        @Query("action") action: String = "regenerate_invite",
        @Body request: GroupIdRequest
    ): GroupRegenerateInviteResponse

    @POST("api/groups.php")
    suspend fun sendGroupPoll(
        @Query("action") action: String = "send",
        @Body request: GroupPollCreateRequest
    ): GroupSendMessageResponse

    @POST("api/groups.php")
    suspend fun voteGroupPoll(
        @Query("action") action: String = "vote_poll",
        @Body request: GroupVotePollRequest
    ): GroupVotePollResponse

    @POST("api/groups.php")
    suspend fun toggleGroupMute(
        @Query("action") action: String = "mute_chat",
        @Body request: GroupIdRequest
    ): MuteResponse

    @POST("api/groups.php")
    suspend fun pinGroupMessage(
        @Query("action") action: String = "pin",
        @Body request: GroupDeleteMessageRequest
    ): BaseResponse

    @POST("api/groups.php")
    suspend fun deleteGroupMessage(
        @Query("action") action: String = "delete_message",
        @Body request: GroupDeleteMessageRequest
    ): BaseResponse

    @GET("api/groups.php")
    suspend fun getGroupJoinRequests(
        @Query("action") action: String = "join_requests",
        @Query("group_id") groupId: Int
    ): GroupJoinRequestsResponse

    @POST("api/groups.php")
    suspend fun reviewGroupJoinRequest(
        @Query("action") action: String = "review_join_request",
        @Body request: GroupReviewJoinRequest
    ): BaseResponse

    @GET("api/groups.php")
    suspend fun getGroupBans(
        @Query("action") action: String = "bans",
        @Query("group_id") groupId: Int
    ): GroupBansResponse

    @GET("api/groups.php")
    suspend fun getGroupStats(
        @Query("action") action: String = "stats",
        @Query("group_id") groupId: Int
    ): GroupStatsResponse

    @POST("api/groups.php")
    suspend fun addGroupMemberByUsername(
        @Query("action") action: String = "add_member",
        @Body request: GroupAddMemberRequest
    ): BaseResponse

    @POST("api/groups.php")
    suspend fun editGroupMessage(
        @Query("action") action: String = "edit_message",
        @Body request: GroupEditMessageRequest
    ): BaseResponse

    @POST("api/groups.php")
    suspend fun reactGroupMessage(
        @Query("action") action: String = "react",
        @Body request: GroupReactRequest
    ): GroupReactResponse

    // --- v6.0: Context Notes, Analytics, Audio Spaces ---
    @POST("api/notes.php")
    suspend fun createNote(
        @Query("action") action: String = "create",
        @Body request: CreateNoteRequest
    ): NotesResponse

    @POST("api/notes.php")
    suspend fun voteNote(
        @Query("action") action: String = "vote",
        @Body request: VoteNoteRequest
    ): NotesResponse

    @POST("api/notes.php")
    suspend fun deleteNote(
        @Query("action") action: String = "delete",
        @Body request: DeleteNoteRequest
    ): NotesResponse

    @GET("api/analytics.php")
    suspend fun getAnalytics(
        @Query("days") days: Int = 7
    ): AnalyticsResponse

    @GET("api/spaces.php")
    suspend fun getSpaces(): SpacesResponse

    @GET("api/spaces.php")
    suspend fun pollSpace(
        @Query("space_id") spaceId: Int,
        @Query("after_id") afterId: Long
    ): SpacePollResponse

    @POST("api/spaces.php")
    suspend fun createSpace(
        @Query("action") action: String = "create",
        @Body request: SpaceCreateRequest
    ): SpaceCreateResponse

    @POST("api/spaces.php")
    suspend fun joinSpace(
        @Query("action") action: String = "join",
        @Body request: SpaceIdRequest
    ): BaseResponse

    @POST("api/spaces.php")
    suspend fun leaveSpace(
        @Query("action") action: String = "leave",
        @Body request: SpaceIdRequest
    ): BaseResponse

    @POST("api/spaces.php")
    suspend fun raiseHand(
        @Query("action") action: String = "raise_hand",
        @Body request: SpaceIdRequest
    ): RaiseHandResponse

    @POST("api/spaces.php")
    suspend fun promoteSpace(
        @Query("action") action: String = "promote",
        @Body request: SpacePromoteRequest
    ): BaseResponse

    @POST("api/spaces.php")
    suspend fun endSpace(
        @Query("action") action: String = "end",
        @Body request: SpaceIdRequest
    ): BaseResponse

    // --- v7.0: AI Tools, Stickers, AMA, Communities/Clubs ---
    @GET("api/ai_tools.php")
    suspend fun getStickers(
        @Query("action") action: String = "stickers"
    ): StickersResponse

    @POST("api/ai_tools.php")
    suspend fun translateText(
        @Query("action") action: String = "translate",
        @Body request: TranslateRequest
    ): TranslateResponse

    @POST("api/ai_tools.php")
    suspend fun summarizePost(
        @Query("action") action: String = "summarize",
        @Body request: SummarizeRequest
    ): SummarizeResponse

    @GET("api/ama.php")
    suspend fun getAma(
        @Query("user_id") userId: Int? = null
    ): AmaResponse

    @POST("api/ama.php")
    suspend fun askAma(
        @Query("action") action: String = "ask",
        @Body request: AskAmaRequest
    ): BaseResponse

    @POST("api/ama.php")
    suspend fun answerAma(
        @Query("action") action: String = "answer",
        @Body request: AnswerAmaRequest
    ): AnswerAmaResponse

    @POST("api/ama.php")
    suspend fun deleteAma(
        @Query("action") action: String = "delete",
        @Body request: DeleteAmaRequest
    ): BaseResponse

    @GET("api/clubs.php")
    suspend fun getClubs(
        @Query("category") category: String = "all",
        @Query("q") query: String = ""
    ): ClubsResponse

    @GET("api/clubs.php")
    suspend fun getClubDetail(
        @Query("id") clubId: Int
    ): SingleClubResponse

    @POST("api/clubs.php")
    suspend fun createClub(
        @Query("action") action: String = "create",
        @Body request: CreateClubRequest
    ): CreateClubResponse

    @POST("api/clubs.php")
    suspend fun toggleJoinClub(
        @Query("action") action: String = "join",
        @Body request: JoinClubRequest
    ): JoinClubResponse

    // --- v9.0: Payme, Click, Hamyon, Post Donat va Live Sovg'alari ---
    @GET("api/payments.php")
    suspend fun getDonateGifts(
        @Query("action") action: String = "donate_gifts"
    ): DonateGiftsResponse

    @GET("api/payments.php")
    suspend fun getWallet(
        @Query("action") action: String = "wallet"
    ): WalletResponse

    @POST("api/payments.php")
    suspend fun createPaymentOrder(
        @Query("action") action: String = "create_order",
        @Body request: CreateOrderRequest
    ): CreateOrderResponse

    @POST("api/payments.php")
    suspend fun confirmSandboxPayment(
        @Query("action") action: String = "confirm_sandbox",
        @Body request: ConfirmSandboxRequest
    ): DonatePostResponse

    @POST("api/payments.php")
    suspend fun buyCoins(
        @Query("action") action: String = "buy_coins",
        @Body request: BuyCoinsRequest
    ): DonatePostResponse

    @POST("api/payments.php")
    suspend fun walletTransfer(
        @Query("action") action: String = "transfer",
        @Body request: WalletTransferRequest
    ): WalletTransferResponse

    @POST("api/payments.php")
    suspend fun redeemPromo(
        @Query("action") action: String = "redeem_promo",
        @Body request: RedeemPromoRequest
    ): RedeemPromoResponse

    @POST("api/payments.php")
    suspend fun donatePost(
        @Query("action") action: String = "donate_post",
        @Body request: DonatePostRequest
    ): DonatePostResponse

    @POST("api/payments.php")
    suspend fun unlockPaidPost(
        @Query("action") action: String = "unlock_paid_post",
        @Body request: PostIdPayRequest
    ): DonatePostResponse

    @POST("api/payments.php")
    suspend fun buyStreamTicket(
        @Query("action") action: String = "buy_stream_ticket",
        @Body request: StreamIdRequest
    ): BuyStreamTicketResponse

    @POST("api/payments.php")
    suspend fun donateStream(
        @Query("action") action: String = "donate_stream",
        @Body request: DonateStreamRequest
    ): DonateStreamResponse

    @POST("api/rtc.php")
    suspend fun sendStreamGift(
        @Query("action") action: String = "stream_send_gift",
        @Body request: SendGiftRequest
    ): SendGiftResponse

    // --- v10.0: Admin Panel ---
    @GET("api/admin.php")
    suspend fun getAdminDashboard(
        @Query("action") action: String = "dashboard"
    ): AdminDashboardResponse

    @GET("api/admin.php")
    suspend fun getAdminUsers(
        @Query("action") action: String = "users",
        @Query("q") q: String = "",
        @Query("filter") filter: String = "all"
    ): AdminUsersResponse

    @GET("api/admin.php")
    suspend fun getAdminVerificationRequests(
        @Query("action") action: String = "verification_requests",
        @Query("status") status: String = "pending"
    ): AdminVerificationListResponse

    @POST("api/admin.php")
    suspend fun reviewAdminVerification(
        @Query("action") action: String = "review_verification",
        @Body request: AdminReviewVerificationRequest
    ): BaseResponse

    @GET("api/admin.php")
    suspend fun getAdminPosts(
        @Query("action") action: String = "posts",
        @Query("q") q: String = ""
    ): AdminPostsResponse

    @GET("api/admin.php")
    suspend fun getAdminStreams(
        @Query("action") action: String = "streams"
    ): AdminStreamsResponse

    @GET("api/admin.php")
    suspend fun getAdminCommunities(
        @Query("action") action: String = "communities",
        @Query("q") q: String = ""
    ): AdminCommunitiesResponse

    @GET("api/admin.php")
    suspend fun getAdminPayments(
        @Query("action") action: String = "payments"
    ): AdminPaymentsResponse

    @POST("api/admin.php")
    suspend fun resolveReport(
        @Query("action") action: String = "resolve_report",
        @Body request: ResolveReportRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminToggleBan(
        @Query("action") action: String = "toggle_ban",
        @Body request: AdminBanRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminToggleVerify(
        @Query("action") action: String = "toggle_verify",
        @Body request: AdminUserIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminAdjustWallet(
        @Query("action") action: String = "adjust_wallet",
        @Body request: AdminAdjustWalletRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminDeletePost(
        @Query("action") action: String = "delete_post",
        @Body request: PostIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminEndStream(
        @Query("action") action: String = "end_stream",
        @Body request: AdminStreamIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminEndSpace(
        @Query("action") action: String = "end_space",
        @Body request: AdminSpaceIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminDeleteClub(
        @Query("action") action: String = "delete_club",
        @Body request: AdminClubIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminDeleteGroup(
        @Query("action") action: String = "delete_group",
        @Body request: AdminGroupIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminToggleGroupVerify(
        @Query("action") action: String = "toggle_group_verify",
        @Body request: AdminGroupIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminToggleGroupFreeze(
        @Query("action") action: String = "toggle_group_freeze",
        @Body request: AdminGroupIdRequest
    ): BaseResponse

    @GET("api/admin.php")
    suspend fun getAdminGroupMessages(
        @Query("action") action: String = "group_messages",
        @Query("group_id") groupId: Int
    ): AdminGroupMessagesResponse

    @POST("api/admin.php")
    suspend fun adminDeleteGroupMessage(
        @Query("action") action: String = "delete_group_message",
        @Body request: GroupDeleteMessageRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminCreateOfficialGroup(
        @Query("action") action: String = "create_official_group",
        @Body request: AdminCreateOfficialGroupRequest
    ): GroupCreateResponse

    @GET("api/admin.php")
    suspend fun getAdminGroupOverview(
        @Query("action") action: String = "group_overview",
        @Query("group_id") groupId: Int
    ): AdminGroupOverviewResponse

    @POST("api/admin.php")
    suspend fun adminUpdateGroupSettings(
        @Query("action") action: String = "update_group_admin_settings",
        @Body request: AdminUpdateGroupSettingsRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminCancelPayment(
        @Query("action") action: String = "cancel_payment",
        @Body request: AdminTxIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminSaveSettings(
        @Query("action") action: String = "save_settings",
        @Body request: AdminSaveSettingsRequest
    ): AdminSettingsResponse

    @POST("api/admin.php")
    suspend fun adminBroadcast(
        @Query("action") action: String = "broadcast_notification",
        @Body request: AdminBroadcastRequest
    ): BaseResponse

    @GET("api/admin.php")
    suspend fun getAdminComments(
        @Query("action") action: String = "comments",
        @Query("q") q: String = ""
    ): AdminCommentsResponse

    @GET("api/admin.php")
    suspend fun getAdminAuditLogs(
        @Query("action") action: String = "audit_logs",
        @Query("limit") limit: Int = 80
    ): AdminAuditLogsResponse

    @GET("api/admin.php")
    suspend fun getAdminUserDetail(
        @Query("action") action: String = "user_detail",
        @Query("user_id") userId: Int
    ): AdminUserDetailResponse

    @POST("api/admin.php")
    suspend fun adminCreateUser(
        @Query("action") action: String = "create_user",
        @Body request: AdminCreateUserRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminResetUserPassword(
        @Query("action") action: String = "reset_user_password",
        @Body request: AdminResetPasswordRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminDeleteUser(
        @Query("action") action: String = "delete_user",
        @Body request: AdminUserIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminWarnUser(
        @Query("action") action: String = "warn_user",
        @Body request: AdminWarnUserRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminRevokeUserSessions(
        @Query("action") action: String = "revoke_user_sessions",
        @Body request: AdminUserIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminSetPostStatus(
        @Query("action") action: String = "set_post_status",
        @Body request: AdminPostStatusRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminDeleteComment(
        @Query("action") action: String = "delete_comment",
        @Body request: AdminCommentIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminApprovePayment(
        @Query("action") action: String = "approve_payment",
        @Body request: AdminTxIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminCleanupSystem(
        @Query("action") action: String = "cleanup_system",
        @Body request: Map<String, String> = emptyMap()
    ): BaseResponse

    @GET("api/admin.php")
    suspend fun getAdminPromos(
        @Query("action") action: String = "promos"
    ): AdminPromosResponse

    @POST("api/admin.php")
    suspend fun adminCreatePromo(
        @Query("action") action: String = "create_promo",
        @Body request: AdminCreatePromoRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminTogglePromo(
        @Query("action") action: String = "toggle_promo",
        @Body request: AdminPromoIdRequest
    ): BaseResponse

    @POST("api/admin.php")
    suspend fun adminDeletePromo(
        @Query("action") action: String = "delete_promo",
        @Body request: AdminPromoIdRequest
    ): BaseResponse

    // --- v17.0 Mega-Update Endpointlar ---
    @POST("api/posts.php")
    suspend fun answerQuiz(
        @Query("action") action: String = "answer_quiz",
        @Body request: AnswerQuizRequest
    ): AnswerQuizResponse

    @POST("api/posts.php")
    suspend fun setPostVisibility(
        @Query("action") action: String = "set_visibility",
        @Body request: SetPostVisibilityRequest
    ): BaseResponse

    @POST("api/messages.php")
    suspend fun pinMessage(
        @Query("action") action: String = "pin",
        @Body request: MessageIdRequest
    ): BaseResponse

    @POST("api/messages.php")
    suspend fun archiveConversation(
        @Query("action") action: String = "archive",
        @Body request: ArchiveConversationRequest
    ): BaseResponse

    @POST("api/messages.php")
    suspend fun forwardMessage(
        @Query("action") action: String = "forward",
        @Body request: ForwardMessageRequest
    ): BaseResponse

    @GET("api/features.php")
    suspend fun getLeaderboard(
        @Query("action") action: String = "leaderboard"
    ): LeaderboardResponse

    @GET("api/features.php")
    suspend fun getCloseFriends(
        @Query("action") action: String = "close_friends"
    ): CloseFriendsResponse

    @POST("api/features.php")
    suspend fun toggleCloseFriend(
        @Query("action") action: String = "close_friends",
        @Body request: FollowRequest
    ): BaseResponse

    @GET("api/features.php")
    suspend fun getHighlights(
        @Query("action") action: String = "highlights",
        @Query("user_id") userId: Int? = null
    ): HighlightsResponse

    @GET("api/features.php")
    suspend fun getVipStatus(
        @Query("action") action: String = "vip",
        @Query("creator_id") creatorId: Int? = null
    ): VipStatusResponse

    @POST("api/features.php")
    suspend fun setVipPriceOrSubscribe(
        @Query("action") action: String = "vip",
        @Body request: Map<String, Any>
    ): VipStatusResponse

    @GET("api/features.php")
    suspend fun getMyPayouts(
        @Query("action") action: String = "payouts"
    ): PayoutsResponse

    @POST("api/features.php")
    suspend fun createPayout(
        @Query("action") action: String = "payouts",
        @Body request: CreatePayoutRequest
    ): BaseResponse

    @GET("api/features.php")
    suspend fun getWatchParties(
        @Query("action") action: String = "watch_parties"
    ): WatchPartiesResponse

    @GET("api/features.php")
    suspend fun getWatchPartyDetail(
        @Query("action") action: String = "watch_parties",
        @Query("party_id") partyId: Int,
        @Query("after_id") afterId: Int = 0
    ): WatchPartyDetailResponse

    @Multipart
    @POST("api/features.php")
    suspend fun createWatchParty(
        @Query("action") action: String = "watch_parties",
        @Part("sub_action") subAction: RequestBody,
        @Part("title") title: RequestBody,
        @Part("media_url") mediaUrl: RequestBody? = null,
        @Part video: MultipartBody.Part? = null
    ): WatchPartyCreateResponse

    @POST("api/features.php")
    suspend fun syncWatchParty(
        @Query("action") action: String = "watch_parties",
        @Body request: WatchPartySyncRequest
    ): BaseResponse

    @POST("api/features.php")
    suspend fun commentWatchParty(
        @Query("action") action: String = "watch_parties",
        @Body request: WatchPartyCommentRequest
    ): BaseResponse

    @POST("api/features.php")
    suspend fun watchPartyAction(
        @Query("action") action: String = "watch_parties",
        @Body request: WatchPartyActionRequest
    ): BaseResponse

    @GET("api/admin.php")
    suspend fun adminGetPayouts(
        @Query("action") action: String = "payouts",
        @Query("status") status: String = "all"
    ): PayoutsResponse

    @POST("api/admin.php")
    suspend fun adminProcessPayout(
        @Query("action") action: String = "process_payout",
        @Body request: Map<String, Any>
    ): BaseResponse

    @GET("api/features.php")
    suspend fun getCoinShop(
        @Query("action") action: String = "coin_shop"
    ): CoinShopResponse

    @POST("api/features.php")
    suspend fun coinShopAction(
        @Query("action") action: String = "coin_shop",
        @Body request: CoinShopActionRequest
    ): CoinShopResponse

    @GET("api/features.php")
    suspend fun getCoinWheel(
        @Query("action") action: String = "coin_wheel"
    ): CoinWheelResponse

    @POST("api/features.php")
    suspend fun spinCoinWheel(
        @Query("action") action: String = "coin_wheel",
        @Body request: Map<String, String> = mapOf("sub_action" to "spin")
    ): CoinWheelResponse

    // --- Mega Feature Pack Routes ---
    @GET("api/auth.php")
    suspend fun exportUserData(
        @Query("action") action: String = "export_data"
    ): ExportDataResponse

    @POST("api/messages.php")
    suspend fun viewOnceMessage(
        @Query("action") action: String = "view_once",
        @Body request: ViewOnceOpenRequest
    ): ViewOnceOpenResponse

    @POST("api/messages.php")
    suspend fun startChatGame(
        @Query("action") action: String = "game_start",
        @Body request: ChatGameStartRequest
    ): SendMessageResponse

    @POST("api/messages.php")
    suspend fun moveChatGame(
        @Query("action") action: String = "game_move",
        @Body request: ChatGameMoveRequest
    ): ChatGameMoveResponse

    @POST("api/rtc.php")
    suspend fun toggleStreamScreen(
        @Query("action") action: String = "stream_toggle_screen",
        @Body request: StreamIdRequest
    ): StreamToggleScreenResponse

    @POST("api/rtc.php")
    suspend fun assignStreamMod(
        @Query("action") action: String = "stream_assign_mod",
        @Body request: StreamAssignModRequest
    ): BaseResponse

    @POST("api/rtc.php")
    suspend fun kickStreamUser(
        @Query("action") action: String = "stream_kick_user",
        @Body request: StreamKickUserRequest
    ): BaseResponse

    @POST("api/rtc.php")
    suspend fun deleteStreamComment(
        @Query("action") action: String = "stream_delete_comment",
        @Body request: StreamDeleteCommentRequest
    ): BaseResponse

    @POST("api/rtc.php")
    suspend fun saveStreamVod(
        @Query("action") action: String = "stream_save_vod",
        @Body request: StreamSaveVodRequest
    ): StreamSaveVodResponse

    @GET("api/market.php")
    suspend fun getMarket(
        @Query("filter") filter: String = "all",
        @Query("item_type") itemType: String = "",
        @Query("q") q: String = ""
    ): MarketListResponse

    @Multipart
    @POST("api/market.php")
    suspend fun createMarketItem(
        @Part("sub_action") subAction: RequestBody,
        @Part("title") title: RequestBody,
        @Part("description") description: RequestBody,
        @Part("category") category: RequestBody,
        @Part("item_type") itemType: RequestBody,
        @Part("price_uzs") priceUzs: RequestBody,
        @Part("price_coins") priceCoins: RequestBody,
        @Part("stock_count") stockCount: RequestBody,
        @Part image: MultipartBody.Part? = null,
        @Part digitalFile: MultipartBody.Part? = null
    ): MarketActionResponse

    @POST("api/market.php")
    suspend fun marketAction(
        @Body request: MarketActionRequest
    ): MarketActionResponse

    @GET("api/events.php")
    suspend fun getEvents(
        @Query("filter") filter: String = "upcoming",
        @Query("event_id") eventId: Int = 0
    ): EventsListResponse

    @Multipart
    @POST("api/events.php")
    suspend fun createEvent(
        @Part("sub_action") subAction: RequestBody,
        @Part("title") title: RequestBody,
        @Part("description") description: RequestBody,
        @Part("event_type") eventType: RequestBody,
        @Part("location_text") locationText: RequestBody,
        @Part("starts_at") startsAt: RequestBody,
        @Part("capacity") capacity: RequestBody,
        @Part("price_uzs") priceUzs: RequestBody,
        @Part("price_coins") priceCoins: RequestBody,
        @Part cover: MultipartBody.Part? = null
    ): MarketActionResponse

    @POST("api/events.php")
    suspend fun eventRsvp(
        @Body request: EventActionRequest
    ): EventRsvpResponse

    @POST("api/events.php")
    suspend fun eventAction(
        @Body request: EventActionRequest
    ): BaseResponse

    @GET("api/jobs.php")
    suspend fun getJobs(
        @Query("type") type: String = "all",
        @Query("q") q: String = "",
        @Query("job_id") jobId: Int = 0
    ): JobsListResponse

    @POST("api/jobs.php")
    suspend fun jobAction(
        @Body request: JobActionRequest
    ): MarketActionResponse

    @Multipart
    @POST("api/jobs.php")
    suspend fun applyJob(
        @Part("sub_action") subAction: RequestBody,
        @Part("job_id") jobId: RequestBody,
        @Part("cover_note") coverNote: RequestBody,
        @Part("portfolio_url") portfolioUrl: RequestBody? = null,
        @Part cv: MultipartBody.Part? = null
    ): BaseResponse

    @GET("api/features.php")
    suspend fun getReferral(
        @Query("action") action: String = "referral"
    ): ReferralResponse

    @GET("api/features.php")
    suspend fun getCoupons(
        @Query("action") action: String = "coupons"
    ): CouponsListResponse

    @POST("api/features.php")
    suspend fun couponAction(
        @Query("action") action: String = "coupons",
        @Body request: CouponActionRequest
    ): BaseResponse
}
