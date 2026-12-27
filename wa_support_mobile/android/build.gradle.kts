allprojects {
    repositories {
        google()
        mavenCentral()
    }
}

val newBuildDir: Directory =
    rootProject.layout.buildDirectory
        .dir("../../build")
        .get()
rootProject.layout.buildDirectory.value(newBuildDir)

subprojects {
    val newSubprojectBuildDir: Directory = newBuildDir.dir(project.name)
    project.layout.buildDirectory.value(newSubprojectBuildDir)
}

// Keep plugin modules on compileSdk 36 so AAR metadata checks pass.
subprojects {
    afterEvaluate {
        val androidExt = extensions.findByName("android") ?: return@afterEvaluate
        try {
            val getCompileSdk = androidExt.javaClass.methods.firstOrNull { it.name == "getCompileSdk" || it.name == "getCompileSdkVersion" }
            val setCompileSdk = androidExt.javaClass.methods.firstOrNull {
                (it.name == "setCompileSdk" || it.name == "setCompileSdkVersion") && it.parameterCount == 1
            }
            if (setCompileSdk != null) {
                val argType = setCompileSdk.parameterTypes[0]
                if (argType == Int::class.javaPrimitiveType || argType == Integer::class.java) {
                    setCompileSdk.invoke(androidExt, 36)
                }
            }
        } catch (_: Throwable) {
            // Best-effort for Flutter plugins still on older AGP DSLs.
        }
    }
}

tasks.register<Delete>("clean") {
    delete(rootProject.layout.buildDirectory)
}
