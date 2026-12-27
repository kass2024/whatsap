plugins {
    id("com.android.application")
    id("kotlin-android")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
    id("com.google.gms.google-services")
}

android {
    namespace = "com.example.wa_support_mobile"
    compileSdk = maxOf(36, flutter.compileSdkVersion)
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        // Must match google-services.json package_name for FCM.
        applicationId = "com.example.wa_support_mobile"
        // Broad device coverage (Android 6.0+); avoid raising minSdk so sideload stays easy.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
        multiDexEnabled = true
    }

    buildTypes {
        release {
            // Same debug keystore as prior sideload builds so updates install over previous APKs.
            signingConfig = signingConfigs.getByName("debug")
            isMinifyEnabled = false
            isShrinkResources = false
            isDebuggable = false
        }
    }

    // Helps sideload installs on some Android 11–12 OEMs that crash Package Installer
    // when verifying APKs with non-legacy native library packaging (Flutter default).
    packaging {
        jniLibs {
            useLegacyPackaging = true
        }
        resources {
            excludes += setOf(
                "META-INF/DEPENDENCIES",
                "META-INF/LICENSE",
                "META-INF/LICENSE.txt",
                "META-INF/license.txt",
                "META-INF/NOTICE",
                "META-INF/NOTICE.txt",
                "META-INF/notice.txt",
                "META-INF/*.kotlin_module",
            )
        }
    }

    // Single universal APK — avoid ABI splits that block installs on some devices.
    splits {
        abi {
            isEnable = false
        }
    }

    lint {
        checkReleaseBuilds = false
        abortOnError = false
        disable += setOf("EasterEgg", "StopShip")
    }
}

kotlin {
    compilerOptions {
        jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17)
    }
}

flutter {
    source = "../.."
}

dependencies {
    // Required by flutter_local_notifications (java.time APIs on older Android).
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.5")
}
