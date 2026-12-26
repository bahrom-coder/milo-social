package uz.socialmvp.app.util

import android.content.Context
import android.net.Uri
import android.provider.OpenableColumns
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File

/** Shared helpers for copying Android content:// URIs to cache files and building Retrofit multipart parts. */
object UploadHelper {

    fun textPart(value: String): RequestBody =
        value.toRequestBody("text/plain".toMediaType())

    fun queryDisplayName(context: Context, uri: Uri): String {
        context.contentResolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { c ->
            if (c.moveToFirst()) {
                val idx = c.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                if (idx >= 0) {
                    val name = c.getString(idx)
                    if (!name.isNullOrBlank()) return name
                }
            }
        }
        return "file_${System.currentTimeMillis()}"
    }

    fun copyUriToCacheFile(
        context: Context,
        uri: Uri,
        prefix: String,
        maxBytes: Long = 30L * 1024L * 1024L
    ): Pair<File, String>? {
        val rawName = queryDisplayName(context, uri).replace(Regex("[^A-Za-z0-9._-]"), "_")
        val ext = rawName.substringAfterLast('.', "").lowercase().takeIf { it.isNotBlank() }
        val mime = context.contentResolver.getType(uri) ?: "application/octet-stream"
        val fallbackExt = when {
            mime.contains("gif") -> "gif"
            mime.contains("png") -> "png"
            mime.contains("webp") -> "webp"
            mime.contains("jpeg") || mime.contains("jpg") -> "jpg"
            mime.contains("mp4") || mime.contains("video") -> "mp4"
            mime.contains("pdf") -> "pdf"
            else -> ext ?: "bin"
        }
        val finalName = if (rawName.contains('.')) rawName else "${prefix}_${System.currentTimeMillis()}.$fallbackExt"
        val out = File(context.cacheDir, "${prefix}_${System.currentTimeMillis()}_$finalName")
        val ok = runCatching {
            context.contentResolver.openInputStream(uri)?.use { input ->
                out.outputStream().use { output -> input.copyTo(output) }
            }
            out.exists() && out.length() in 1L..maxBytes
        }.getOrDefault(false)
        return if (ok) {
            out to mime
        } else {
            out.delete()
            null
        }
    }

    fun filePart(fieldName: String, file: File, mimeType: String): MultipartBody.Part =
        MultipartBody.Part.createFormData(fieldName, file.name, file.asRequestBody(mimeType.toMediaTypeOrNull()))
}
