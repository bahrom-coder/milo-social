package uz.socialmvp.app.util

import android.content.ContentValues
import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.LinearGradient
import android.graphics.Paint
import android.graphics.RectF
import android.graphics.Shader
import android.graphics.Typeface
import android.net.Uri
import android.os.Environment
import android.provider.MediaStore
import uz.socialmvp.app.data.model.Post

/**
 * Pure Kotlin QR (Byte mode, ECC-L, Version 1..6) va PNG Share Card generatori (v7.0)
 */
object QrBitmapHelper {

    private val gfExp = IntArray(512)
    private val gfLog = IntArray(256)

    init {
        var x = 1
        for (i in 0 until 255) {
            gfExp[i] = x
            gfLog[x] = i
            x = x shl 1
            if ((x and 0x100) != 0) x = x xor 0x11d
        }
        for (i in 255 until 512) gfExp[i] = gfExp[i - 255]
    }

    private fun gfMul(a: Int, b: Int): Int = if (a == 0 || b == 0) 0 else gfExp[gfLog[a] + gfLog[b]]

    private fun rsPoly(ecLen: Int): IntArray {
        var p = intArrayOf(1)
        for (i in 0 until ecLen) {
            val q = intArrayOf(1, gfExp[i])
            val next = IntArray(p.size + 1)
            for (j in p.indices) {
                for (k in q.indices) {
                    next[j + k] = next[j + k] xor gfMul(p[j], q[k])
                }
            }
            p = next
        }
        return p
    }

    private fun rsEncode(data: IntArray, ecLen: Int): IntArray {
        val gen = rsPoly(ecLen)
        val res = IntArray(data.size + ecLen)
        data.copyInto(res)
        for (i in data.indices) {
            val c = res[i]
            if (c != 0) {
                for (j in gen.indices) {
                    res[i + j] = res[i + j] xor gfMul(gen[j], c)
                }
            }
        }
        return res.copyOfRange(data.size, res.size)
    }

    private data class Spec(val data: Int, val ec: Int, val blocks: Int, val align: IntArray)

    private val specs = mapOf(
        1 to Spec(19, 7, 1, intArrayOf()),
        2 to Spec(34, 10, 1, intArrayOf(6, 18)),
        3 to Spec(55, 15, 1, intArrayOf(6, 22)),
        4 to Spec(80, 20, 1, intArrayOf(6, 26)),
        5 to Spec(108, 26, 1, intArrayOf(6, 30)),
        6 to Spec(136, 18, 2, intArrayOf(6, 34))
    )

    fun generateQrBitmap(text: String, sizePx: Int = 520): Bitmap {
        val bytes = text.toByteArray(Charsets.UTF_8)
        var ver = 1
        while (ver < 6 && bytes.size + 2 > specs[ver]!!.data) ver++
        val sp = specs[ver]!!
        val maxData = sp.data
        val payload = bytes.copyOfRange(0, minOf(bytes.size, maxData - 2))

        val bits = ArrayList<Int>(maxData * 8)
        fun push(v: Int, len: Int) {
            for (i in len - 1 downTo 0) bits.add((v ushr i) and 1)
        }
        push(0b0100, 4)
        push(payload.size, 8)
        payload.forEach { push(it.toInt() and 0xff, 8) }
        push(0, minOf(4, maxData * 8 - bits.size))
        while (bits.size % 8 != 0) bits.add(0)

        val cw = ArrayList<Int>(maxData)
        var idx = 0
        while (idx < bits.size) {
            var v = 0
            for (j in 0 until 8) v = (v shl 1) or bits[idx + j]
            cw.add(v)
            idx += 8
        }
        var pad = 0
        while (cw.size < maxData) {
            cw.add(if (pad % 2 == 0) 0xec else 0x11)
            pad++
        }

        val finalBytes = if (sp.blocks == 2) {
            val half = maxData / 2
            val b1 = cw.subList(0, half).toIntArray()
            val b2 = cw.subList(half, maxData).toIntArray()
            val e1 = rsEncode(b1, sp.ec)
            val e2 = rsEncode(b2, sp.ec)
            val out = IntArray(maxData + sp.ec * 2)
            var k = 0
            for (i in 0 until half) { out[k++] = b1[i]; out[k++] = b2[i] }
            for (i in 0 until sp.ec) { out[k++] = e1[i]; out[k++] = e2[i] }
            out
        } else {
            val d = cw.toIntArray()
            d + rsEncode(d, sp.ec)
        }

        val n = ver * 4 + 17
        val mat = Array(n) { IntArray(n) { -1 } }
        val fixed = Array(n) { BooleanArray(n) }

        fun setF(r: Int, c: Int, v: Boolean) {
            if (r in 0 until n && c in 0 until n) {
                mat[r][c] = if (v) 1 else 0
                fixed[r][c] = true
            }
        }

        fun finder(r0: Int, c0: Int) {
            for (r in -1..7) for (c in -1..7) {
                val rr = r0 + r; val cc = c0 + c
                if (rr !in 0 until n || cc !in 0 until n) continue
                val outer = r in 0..6 && c in 0..6 && (r == 0 || r == 6 || c == 0 || c == 6)
                val core = r in 2..4 && c in 2..4
                setF(rr, cc, outer || core)
            }
        }

        finder(0, 0); finder(0, n - 7); finder(n - 7, 0)
        if (sp.align.size >= 2) {
            val p = sp.align[1]
            for (dr in -2..2) for (dc in -2..2) {
                setF(p + dr, p + dc, kotlin.math.abs(dr) == 2 || kotlin.math.abs(dc) == 2 || (dr == 0 && dc == 0))
            }
        }
        for (i in 8 until n - 8) {
            setF(6, i, i % 2 == 0)
            setF(i, 6, i % 2 == 0)
        }
        setF(n - 8, 8, true)
        for (i in 0 until 9) if (i != 6) {
            fixed[8][i] = true
            fixed[i][8] = true
        }
        for (i in 0 until 8) {
            fixed[8][n - 1 - i] = true
            fixed[n - 1 - i][8] = true
        }

        val totalBits = finalBytes.size * 8
        var bIdx = 0
        var up = true
        var col = n - 1
        while (col >= 1) {
            if (col == 6) col--
            for (step in 0 until n) {
                val r = if (up) n - 1 - step else step
                for (dc in 0..1) {
                    val c = col - dc
                    if (fixed[r][c]) continue
                    val bit = if (bIdx < totalBits) ((finalBytes[bIdx ushr 3] ushr (7 - (bIdx and 7))) and 1).also { bIdx++ } else 0
                    mat[r][c] = if ((r + c) % 2 == 0) bit xor 1 else bit
                }
            }
            up = !up
            col -= 2
        }

        val fmt = 0x77c4
        val c1 = arrayOf(8 to 0, 8 to 1, 8 to 2, 8 to 3, 8 to 4, 8 to 5, 8 to 7, 8 to 8, 7 to 8, 5 to 8, 4 to 8, 3 to 8, 2 to 8, 1 to 8, 0 to 8)
        val c2 = arrayOf((n - 1) to 8, (n - 2) to 8, (n - 3) to 8, (n - 4) to 8, (n - 5) to 8, (n - 6) to 8, (n - 7) to 8, 8 to (n - 8), 8 to (n - 7), 8 to (n - 6), 8 to (n - 5), 8 to (n - 4), 8 to (n - 3), 8 to (n - 2), 8 to (n - 1))
        for (i in 0 until 15) {
            val bit = (fmt ushr (14 - i)) and 1
            mat[c1[i].first][c1[i].second] = bit
            mat[c2[i].first][c2[i].second] = bit
        }

        val quiet = 3
        val cells = n + quiet * 2
        val bmp = Bitmap.createBitmap(sizePx, sizePx, Bitmap.Config.ARGB_8888)
        val canvas = Canvas(bmp)
        canvas.drawColor(Color.WHITE)
        val paint = Paint().apply { color = Color.parseColor("#0F172A") }
        val cell = sizePx.toFloat() / cells
        for (r in 0 until n) {
            for (c in 0 until n) {
                if (mat[r][c] == 1) {
                    val left = (c + quiet) * cell
                    val top = (r + quiet) * cell
                    canvas.drawRect(left, top, left + cell + 0.5f, top + cell + 0.5f, paint)
                }
            }
        }
        return bmp
    }

    fun createPostShareCardBitmap(post: Post, appName: String = "Milo"): Bitmap {
        val brand = appName.trim().ifBlank { "Milo" }
        val bmp = Bitmap.createBitmap(1080, 1080, Bitmap.Config.ARGB_8888)
        val canvas = Canvas(bmp)

        val bgPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            shader = LinearGradient(0f, 0f, 1080f, 1080f, Color.parseColor("#1E3A8A"), Color.parseColor("#6366F1"), Shader.TileMode.CLAMP)
        }
        canvas.drawRect(0f, 0f, 1080f, 1080f, bgPaint)

        val cardPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.WHITE }
        canvas.drawRoundRect(RectF(72f, 92f, 1008f, 988f), 36f, 36f, cardPaint)

        val logoPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.parseColor("#2563EB") }
        canvas.drawRoundRect(RectF(128f, 150f, 184f, 206f), 14f, 14f, logoPaint)

        val sPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.WHITE
            textSize = 34f
            typeface = Typeface.DEFAULT_BOLD
        }
        canvas.drawText(brand.first().uppercaseChar().toString(), 142f, 190f, sPaint)

        val authorPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#0F172A")
            textSize = 36f
            typeface = Typeface.DEFAULT_BOLD
        }
        canvas.drawText("@${post.username}", 206f, 178f, authorPaint)

        val subPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#64748B")
            textSize = 24f
        }
        canvas.drawText("$brand ijtimoiy tarmog'i", 206f, 212f, subPaint)

        val bodyPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#0F172A")
            textSize = 38f
        }
        val raw = post.content.ifBlank { post.debate?.topic ?: "[Media post]" }.replace("||", "")
        val words = raw.replace("\n", " ").split(" ")
        var line = ""
        var y = 310f
        var count = 0
        for (w in words) {
            val test = if (line.isEmpty()) w else "$line $w"
            if (bodyPaint.measureText(test) > 820f && line.isNotEmpty()) {
                canvas.drawText(line, 128f, y, bodyPaint)
                y += 56f
                count++
                line = w
                if (count >= 9) break
            } else {
                line = test
            }
        }
        if (line.isNotEmpty() && count < 10) {
            canvas.drawText(line, 128f, y, bodyPaint)
        }

        val statsPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#64748B")
            textSize = 26f
            typeface = Typeface.DEFAULT_BOLD
        }
        canvas.drawText("♥ ${post.likesCount}    💬 ${post.commentsCount}    👁 ${post.viewsCount}", 128f, 938f, statsPaint)
        return bmp
    }

    fun saveBitmapToGallery(context: Context, bmp: Bitmap, filename: String, folderName: String = "Milo"): Uri? {
        val safeFolder = folderName.trim().replace(Regex("[^a-zA-Z0-9_-]+"), "").ifBlank { "Milo" }
        val values = ContentValues().apply {
            put(MediaStore.Images.Media.DISPLAY_NAME, filename)
            put(MediaStore.Images.Media.MIME_TYPE, "image/png")
            put(MediaStore.Images.Media.RELATIVE_PATH, Environment.DIRECTORY_PICTURES + "/$safeFolder")
        }
        val uri = context.contentResolver.insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, values) ?: return null
        context.contentResolver.openOutputStream(uri)?.use { out ->
            bmp.compress(Bitmap.CompressFormat.PNG, 100, out)
        }
        return uri
    }
}
