import java.security.KeyStore
import java.security.MessageDigest
import java.time.Instant

plugins {
    id("com.android.application")
    // START: FlutterFire Configuration
    id("com.google.gms.google-services")
    // END: FlutterFire Configuration
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

val signingDir = file(System.getProperty("user.home")).resolve(".complitrack")
val releaseStore = signingDir.resolve("release.p12")
val passwordFile = signingDir.resolve("release.password")
val releasePassword = if (passwordFile.isFile) passwordFile.readText().trim() else null

android {
    namespace = "ph.edu.ustp.complitrack"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = "28.2.13676358"

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // TODO: Specify your own unique Application ID (https://developer.android.com/studio/build/application-id.html).
        applicationId = "ph.edu.ustp.complitrack"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        create("release") {
            storeFile = releaseStore
            storeType = "PKCS12"
            storePassword = releasePassword
            keyAlias = "complitrack"
            keyPassword = releasePassword
        }
    }

    buildTypes {
        release {
            signingConfig = signingConfigs.getByName("release")
        }
    }
}

// Use one UTC clock across developer machines and CI, independent of workflow counters.
androidComponents {
    onVariants(selector().withBuildType("release")) { variant ->
        val code = Instant.now().epochSecond - Instant.parse("2025-01-01T00:00:00Z").epochSecond
        require(code in 116L..2100000000L) { "Check the build machine clock" }
        variant.outputs.forEach { it.versionCode.set(code.toInt()) }
    }
}

val verifyReleaseKey = tasks.register("verifyReleaseKey") {
    doLast {
        check(releaseStore.isFile && !releasePassword.isNullOrBlank()) {
            "Missing CompliTrack release credentials. See mobile/ANDROID_SIGNING.md"
        }
        val keyStore = KeyStore.getInstance("PKCS12")
        releaseStore.inputStream().use { keyStore.load(it, releasePassword!!.toCharArray()) }
        val certificate = requireNotNull(keyStore.getCertificate("complitrack"))
        val fingerprint = MessageDigest.getInstance("SHA-256").digest(certificate.encoded)
            .joinToString("") { "%02x".format(it) }
        check(fingerprint == "591309f8f34af8be2ed239cf1f9ed0e5afde3fb53af7f1ea5e5a3acf54cf2479") {
            "Unexpected CompliTrack signing certificate"
        }
    }
}

tasks.matching { it.name == "preReleaseBuild" }.configureEach { dependsOn(verifyReleaseKey) }

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

dependencies {
    implementation("com.google.firebase:firebase-installations:20.0.0")
}
