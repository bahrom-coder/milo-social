package uz.socialmvp.app.fcm

import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.os.Build
import androidx.core.app.NotificationCompat
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.RegisterFcmRequest
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.ui.detail.PostDetailActivity
import uz.socialmvp.app.ui.feed.FeedActivity
import uz.socialmvp.app.ui.messages.MessagesActivity
import uz.socialmvp.app.ui.notifications.NotificationsActivity
import uz.socialmvp.app.ui.rtc.LiveStreamActivity

class SocialMessagingService : FirebaseMessagingService() {

    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    override fun onNewToken(token: String) {
        super.onNewToken(token)
        val tokenManager = TokenManager(applicationContext)
        tokenManager.saveFcmToken(token)

        if (tokenManager.isLoggedIn()) {
            scope.launch {
                try {
                    RetrofitClient.getApiService(tokenManager)
                        .registerFcm(request = RegisterFcmRequest(fcmToken = token))
                } catch (_: Exception) {
                }
            }
        }
    }

    override fun onMessageReceived(message: RemoteMessage) {
        super.onMessageReceived(message)

        val title = message.notification?.title ?: TokenManager(applicationContext).getAppName()
        val body = message.notification?.body ?: return
        val type = message.data["type"].orEmpty()
        val postId = message.data["post_id"]?.toIntOrNull()
        val actorId = message.data["actor_id"]?.toIntOrNull()

        val intent = when {
            type == "call" ->
                Intent(this, FeedActivity::class.java)
            type == "live" ->
                Intent(this, LiveStreamActivity::class.java)
            type == "message" && actorId != null && actorId > 0 ->
                Intent(this, MessagesActivity::class.java).putExtra(MessagesActivity.EXTRA_USER_ID, actorId)
            postId != null && postId > 0 ->
                Intent(this, PostDetailActivity::class.java).putExtra(PostDetailActivity.EXTRA_POST_ID, postId)
            else ->
                Intent(this, NotificationsActivity::class.java)
        }.apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
        }

        val pendingIntent = PendingIntent.getActivity(
            this,
            System.currentTimeMillis().toInt(),
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val manager = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                CHANNEL_ID,
                "Ijtimoiy bildirishnomalar",
                NotificationManager.IMPORTANCE_DEFAULT
            )
            manager.createNotificationChannel(channel)
        }

        val notification = NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(android.R.drawable.ic_dialog_info)
            .setContentTitle(title)
            .setContentText(body)
            .setAutoCancel(true)
            .setContentIntent(pendingIntent)
            .build()

        manager.notify(System.currentTimeMillis().toInt(), notification)
    }

    companion object {
        private const val CHANNEL_ID = "social_mvp_notifications"
    }
}
