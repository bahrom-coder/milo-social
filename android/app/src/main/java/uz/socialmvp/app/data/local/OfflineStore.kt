package uz.socialmvp.app.data.local

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import com.google.gson.Gson
import com.google.gson.reflect.TypeToken
import uz.socialmvp.app.data.model.ConversationItem
import uz.socialmvp.app.data.model.DirectMessage
import uz.socialmvp.app.data.model.Post
import uz.socialmvp.app.data.model.StoryGroupDto

data class PendingOutboxItem(
    val id: Long,
    val kind: String,
    val targetId: Int,
    val content: String,
    val extraJson: String,
    val createdAt: Long
)

data class PendingPostExtra(
    val postType: String = "standard",
    val visibility: String = "public",
    val expireHours: Int? = null
)

data class PendingMessageExtra(
    val replyToId: Int? = null
)

/**
 * Native SQLite offline cache & outbox queue:
 * caches feed posts by mode, stories, conversations, and DM threads,
 * and queues failed outgoing text messages / posts while offline.
 */
class OfflineStore(context: Context) : SQLiteOpenHelper(
    context.applicationContext,
    DB_NAME,
    null,
    DB_VERSION
) {
    private val gson = Gson()

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL(
            """
            CREATE TABLE IF NOT EXISTS feed_cache (
                cache_key TEXT PRIMARY KEY,
                payload_json TEXT NOT NULL,
                updated_at INTEGER NOT NULL
            )
            """.trimIndent()
        )
        db.execSQL(
            """
            CREATE TABLE IF NOT EXISTS thread_cache (
                peer_id INTEGER PRIMARY KEY,
                payload_json TEXT NOT NULL,
                updated_at INTEGER NOT NULL
            )
            """.trimIndent()
        )
        db.execSQL(
            """
            CREATE TABLE IF NOT EXISTS pending_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kind TEXT NOT NULL,
                target_id INTEGER NOT NULL DEFAULT 0,
                content TEXT NOT NULL,
                extra_json TEXT NOT NULL DEFAULT '{}',
                created_at INTEGER NOT NULL
            )
            """.trimIndent()
        )
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {
        db.execSQL("DROP TABLE IF EXISTS feed_cache")
        db.execSQL("DROP TABLE IF EXISTS thread_cache")
        db.execSQL("DROP TABLE IF EXISTS pending_outbox")
        onCreate(db)
    }

    @Synchronized
    fun saveFeed(mode: String, posts: List<Post>) {
        val trimmed = posts.take(MAX_CACHED_POSTS)
        putCache("feed_$mode", gson.toJson(trimmed))
    }

    @Synchronized
    fun loadFeed(mode: String): List<Post> {
        val json = getCache("feed_$mode") ?: return emptyList()
        return runCatching {
            val type = object : TypeToken<List<Post>>() {}.type
            gson.fromJson<List<Post>>(json, type) ?: emptyList()
        }.getOrDefault(emptyList())
    }

    @Synchronized
    fun saveStories(groups: List<StoryGroupDto>) {
        putCache("stories", gson.toJson(groups.take(MAX_CACHED_STORIES)))
    }

    @Synchronized
    fun loadStories(): List<StoryGroupDto> {
        val json = getCache("stories") ?: return emptyList()
        return runCatching {
            val type = object : TypeToken<List<StoryGroupDto>>() {}.type
            gson.fromJson<List<StoryGroupDto>>(json, type) ?: emptyList()
        }.getOrDefault(emptyList())
    }

    @Synchronized
    fun saveConversations(items: List<ConversationItem>) {
        putCache("conversations", gson.toJson(items.take(MAX_CACHED_CONVS)))
    }

    @Synchronized
    fun loadConversations(): List<ConversationItem> {
        val json = getCache("conversations") ?: return emptyList()
        return runCatching {
            val type = object : TypeToken<List<ConversationItem>>() {}.type
            gson.fromJson<List<ConversationItem>>(json, type) ?: emptyList()
        }.getOrDefault(emptyList())
    }

    @Synchronized
    fun saveThread(peerId: Int, messages: List<DirectMessage>) {
        if (peerId <= 0) return
        val values = ContentValues().apply {
            put("peer_id", peerId)
            put("payload_json", gson.toJson(messages.takeLast(MAX_CACHED_MESSAGES)))
            put("updated_at", System.currentTimeMillis())
        }
        writableDatabase.insertWithOnConflict(
            "thread_cache",
            null,
            values,
            SQLiteDatabase.CONFLICT_REPLACE
        )
    }

    @Synchronized
    fun loadThread(peerId: Int): List<DirectMessage> {
        if (peerId <= 0) return emptyList()
        readableDatabase.rawQuery(
            "SELECT payload_json FROM thread_cache WHERE peer_id = ?",
            arrayOf(peerId.toString())
        ).use { cursor ->
            if (!cursor.moveToFirst()) return emptyList()
            val json = cursor.getString(0) ?: return emptyList()
            return runCatching {
                val type = object : TypeToken<List<DirectMessage>>() {}.type
                gson.fromJson<List<DirectMessage>>(json, type) ?: emptyList()
            }.getOrDefault(emptyList())
        }
    }

    @Synchronized
    fun enqueuePendingMessage(peerId: Int, body: String, replyToId: Int? = null): PendingOutboxItem {
        val now = System.currentTimeMillis()
        val extra = gson.toJson(PendingMessageExtra(replyToId = replyToId))
        val values = ContentValues().apply {
            put("kind", KIND_MESSAGE)
            put("target_id", peerId)
            put("content", body)
            put("extra_json", extra)
            put("created_at", now)
        }
        val rowId = writableDatabase.insert("pending_outbox", null, values)
        return PendingOutboxItem(rowId, KIND_MESSAGE, peerId, body, extra, now)
    }

    @Synchronized
    fun enqueuePendingPost(
        body: String,
        postType: String = "standard",
        visibility: String = "public",
        expireHours: Int? = null
    ): PendingOutboxItem {
        val now = System.currentTimeMillis()
        val extra = gson.toJson(PendingPostExtra(postType, visibility, expireHours))
        val values = ContentValues().apply {
            put("kind", KIND_POST)
            put("target_id", 0)
            put("content", body)
            put("extra_json", extra)
            put("created_at", now)
        }
        val rowId = writableDatabase.insert("pending_outbox", null, values)
        return PendingOutboxItem(rowId, KIND_POST, 0, body, extra, now)
    }

    @Synchronized
    fun getPendingItems(kind: String? = null, targetId: Int? = null): List<PendingOutboxItem> {
        val whereParts = mutableListOf<String>()
        val args = mutableListOf<String>()
        if (!kind.isNullOrBlank()) {
            whereParts += "kind = ?"
            args += kind
        }
        if (targetId != null) {
            whereParts += "target_id = ?"
            args += targetId.toString()
        }
        val where = if (whereParts.isEmpty()) "" else "WHERE " + whereParts.joinToString(" AND ")
        val list = mutableListOf<PendingOutboxItem>()
        readableDatabase.rawQuery(
            "SELECT id, kind, target_id, content, extra_json, created_at FROM pending_outbox $where ORDER BY id ASC",
            args.toTypedArray()
        ).use { c ->
            while (c.moveToNext()) {
                list += PendingOutboxItem(
                    id = c.getLong(0),
                    kind = c.getString(1) ?: "",
                    targetId = c.getInt(2),
                    content = c.getString(3) ?: "",
                    extraJson = c.getString(4) ?: "{}",
                    createdAt = c.getLong(5)
                )
            }
        }
        return list
    }

    @Synchronized
    fun deletePendingItem(id: Long) {
        writableDatabase.delete("pending_outbox", "id = ?", arrayOf(id.toString()))
    }

    @Synchronized
    fun countPendingItems(kind: String? = null): Int {
        val sql = if (kind.isNullOrBlank()) {
            "SELECT COUNT(*) FROM pending_outbox"
        } else {
            "SELECT COUNT(*) FROM pending_outbox WHERE kind = ?"
        }
        val args = if (kind.isNullOrBlank()) emptyArray() else arrayOf(kind)
        readableDatabase.rawQuery(sql, args).use { c ->
            return if (c.moveToFirst()) c.getInt(0) else 0
        }
    }

    @Synchronized
    fun clearAll() {
        writableDatabase.delete("feed_cache", null, null)
        writableDatabase.delete("thread_cache", null, null)
        writableDatabase.delete("pending_outbox", null, null)
    }

    private fun putCache(key: String, json: String) {
        val values = ContentValues().apply {
            put("cache_key", key)
            put("payload_json", json)
            put("updated_at", System.currentTimeMillis())
        }
        writableDatabase.insertWithOnConflict(
            "feed_cache",
            null,
            values,
            SQLiteDatabase.CONFLICT_REPLACE
        )
    }

    private fun getCache(key: String): String? {
        readableDatabase.rawQuery(
            "SELECT payload_json FROM feed_cache WHERE cache_key = ?",
            arrayOf(key)
        ).use { c ->
            return if (c.moveToFirst()) c.getString(0) else null
        }
    }

    companion object {
        private const val DB_NAME = "milo_offline.db"
        private const val DB_VERSION = 1
        private const val MAX_CACHED_POSTS = 60
        private const val MAX_CACHED_STORIES = 40
        private const val MAX_CACHED_CONVS = 60
        private const val MAX_CACHED_MESSAGES = 100
        const val KIND_MESSAGE = "message"
        const val KIND_POST = "post"
    }
}
