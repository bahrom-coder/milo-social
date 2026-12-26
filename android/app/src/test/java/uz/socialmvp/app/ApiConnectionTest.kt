package uz.socialmvp.app

import kotlinx.coroutines.runBlocking
import okhttp3.OkHttpClient
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.remote.ApiService
import uz.socialmvp.app.data.remote.RetrofitClient
import java.util.concurrent.TimeUnit

class ApiConnectionTest {

    @Test
    fun defaultBaseUrlPointsToFastpayy() {
        assertEquals("https://fastpayy.uz/", BuildConfig.DEFAULT_BASE_URL)
        assertEquals("https://fastpayy.uz/", RetrofitClient.getBaseUrl())
    }

    @Test
    fun normalizeAndResolveUrlsCorrectly() {
        assertEquals("https://fastpayy.uz/", TokenManager.normalizeServerUrl("fastpayy.uz"))
        assertEquals("http://10.0.2.2:8088/", TokenManager.normalizeServerUrl("http://10.0.2.2:8088"))
        assertEquals(
            "https://fastpayy.uz/uploads/avatar.png",
            RetrofitClient.resolveUrl("/uploads/avatar.png")
        )
        assertEquals(
            "https://fastpayy.uz/assets/gifts/heart.gif",
            RetrofitClient.resolveUrl("assets/gifts/heart.gif")
        )
        assertEquals(
            "https://cdn.example.com/pic.jpg",
            RetrofitClient.resolveUrl("https://cdn.example.com/pic.jpg")
        )
        assertEquals("", RetrofitClient.resolveUrl(null))
    }

    @Test
    fun liveFastpayyApiDeserializesWithAndroidModels() = runBlocking {
        val client = OkHttpClient.Builder()
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(15, TimeUnit.SECONDS)
            .build()

        val api = Retrofit.Builder()
            .baseUrl(BuildConfig.DEFAULT_BASE_URL)
            .client(client)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(ApiService::class.java)

        val cfg = api.getAuthConfig()
        assertTrue(cfg.success)
        assertEquals("Milo", cfg.appName)

        val discover = api.getDiscover()
        assertTrue(discover.success)

        val clubs = api.getClubs()
        assertTrue(clubs.success)

        val comments = api.getComments(1)
        assertTrue(comments.success)
    }
}
