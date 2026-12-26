package uz.socialmvp.app.data.remote

import com.google.gson.Gson
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.HttpException
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import uz.socialmvp.app.BuildConfig
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.ApiError
import java.util.concurrent.TimeUnit

object RetrofitClient {

    @Volatile
    private var currentBaseUrl: String = BuildConfig.DEFAULT_BASE_URL

    val BASE_URL: String
        get() = currentBaseUrl

    @Volatile
    private var apiInstance: ApiService? = null

    private val errorGson = Gson()

    fun getBaseUrl(tokenManager: TokenManager? = null): String {
        val url = tokenManager?.getServerUrl() ?: currentBaseUrl
        currentBaseUrl = url
        return url
    }

    fun setBaseUrl(tokenManager: TokenManager, rawUrl: String): String {
        val updated = tokenManager.setServerUrl(rawUrl)
        synchronized(this) {
            currentBaseUrl = updated
            apiInstance = null
        }
        return updated
    }

    fun resolveUrl(path: String?, tokenManager: TokenManager? = null): String {
        val clean = path?.trim().orEmpty()
        if (clean.isEmpty()) return ""
        if (clean.startsWith("http://", ignoreCase = true) ||
            clean.startsWith("https://", ignoreCase = true)
        ) {
            return clean
        }
        val base = getBaseUrl(tokenManager)
        return base + clean.trimStart('/')
    }

    fun getApiService(tokenManager: TokenManager): ApiService {
        val desiredUrl = tokenManager.getServerUrl()
        val existing = apiInstance
        if (existing != null && currentBaseUrl == desiredUrl) {
            return existing
        }
        return synchronized(this) {
            val recheck = apiInstance
            if (recheck != null && currentBaseUrl == desiredUrl) {
                recheck
            } else {
                currentBaseUrl = desiredUrl
                buildApiService(tokenManager, desiredUrl).also { apiInstance = it }
            }
        }
    }

    fun parseError(e: Throwable, fallback: String = "Tarmoq xatoligi"): String {
        if (e is HttpException) {
            val raw = runCatching { e.response()?.errorBody()?.string() }.getOrNull()
            if (!raw.isNullOrBlank()) {
                val parsed = runCatching { errorGson.fromJson(raw, ApiError::class.java)?.error }.getOrNull()
                if (!parsed.isNullOrBlank()) return parsed
            }
            return "Server xatosi (${e.code()})"
        }
        return e.localizedMessage?.takeIf { it.isNotBlank() } ?: fallback
    }

    private fun buildApiService(tokenManager: TokenManager, baseUrl: String): ApiService {
        val authInterceptor = Interceptor { chain ->
            val requestBuilder = chain.request().newBuilder()
                .addHeader("Accept", "application/json")

            val token = tokenManager.getToken()
            if (!token.isNullOrBlank()) {
                requestBuilder.addHeader("Authorization", "Bearer $token")
            }

            chain.proceed(requestBuilder.build())
        }

        val logging = HttpLoggingInterceptor().apply {
            level = if (BuildConfig.DEBUG) HttpLoggingInterceptor.Level.BASIC
            else HttpLoggingInterceptor.Level.NONE
        }

        val client = OkHttpClient.Builder()
            .addInterceptor(authInterceptor)
            .addInterceptor(logging)
            .connectTimeout(20, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()

        return Retrofit.Builder()
            .baseUrl(baseUrl)
            .client(client)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(ApiService::class.java)
    }
}
