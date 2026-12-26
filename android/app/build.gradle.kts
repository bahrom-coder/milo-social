plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    // Firebase Console dan google-services.json qo'shgach quyidagi qatorni yoqing:
    // id("com.google.gms.google-services")
}

android {
    namespace = "uz.socialmvp.app"
    compileSdk = 34

    defaultConfig {
        applicationId = "uz.socialmvp.app"
        minSdk = 24
        targetSdk = 34
        versionCode = 4
        versionName = "4.1"
        buildConfigField("String", "DEFAULT_BASE_URL", "\"https://fastpayy.uz/\"")
    }

    buildFeatures {
        viewBinding = true
        buildConfig = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    kotlinOptions {
        jvmTarget = "17"
    }
}

dependencies {
    implementation("androidx.core:core-ktx:1.13.1")
    implementation("androidx.appcompat:appcompat:1.7.0")
    implementation("com.google.android.material:material:1.12.0")
    implementation("androidx.constraintlayout:constraintlayout:2.1.4")
    implementation("androidx.swiperefreshlayout:swiperefreshlayout:1.1.0")
    implementation("androidx.activity:activity-ktx:1.9.3")

    // Lifecycle & Coroutines
    implementation("androidx.lifecycle:lifecycle-viewmodel-ktx:2.8.7")
    implementation("androidx.lifecycle:lifecycle-runtime-ktx:2.8.7")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.8.1")

    // Retrofit2 + Gson + OkHttp
    implementation("com.squareup.retrofit2:retrofit:2.11.0")
    implementation("com.squareup.retrofit2:converter-gson:2.11.0")
    implementation("com.squareup.okhttp3:logging-interceptor:4.12.0")

    // Coil (rasmlar, avatarlar va animatsiyali GIF sovg'alar)
    implementation("io.coil-kt:coil:2.7.0")
    implementation("io.coil-kt:coil-gif:2.7.0")

    // Media3 ExoPlayer (Ilova ichida video va fullscreen ijro)
    implementation("androidx.media3:media3-exoplayer:1.4.1")
    implementation("androidx.media3:media3-ui:1.4.1")

    // Biometric & App Lock (PIN + barmoq izi qulfi)
    implementation("androidx.biometric:biometric:1.1.0")

    // WebRTC (Audio/Video qo'ng'iroq va Livestream)
    implementation("io.getstream:stream-webrtc-android:1.3.10")

    // Firebase Cloud Messaging (Push-bildirishnomalar)
    implementation(platform("com.google.firebase:firebase-bom:33.5.1"))
    implementation("com.google.firebase:firebase-messaging-ktx")

    testImplementation("junit:junit:4.13.2")
}
