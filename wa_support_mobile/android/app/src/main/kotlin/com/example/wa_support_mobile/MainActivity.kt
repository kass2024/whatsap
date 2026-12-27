package com.example.wa_support_mobile

import android.app.NotificationChannel
import android.app.NotificationManager
import android.os.Build
import android.os.Bundle
import io.flutter.embedding.android.FlutterActivity

class MainActivity : FlutterActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        ensureSupportAlertChannel()
        super.onCreate(savedInstanceState)
    }

    private fun ensureSupportAlertChannel() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
            return
        }
        val nm = getSystemService(NotificationManager::class.java) ?: return
        // Recreate channel settings for vibration (Android ignores updates to existing channel
        // importance; deleting + recreating keeps vibration pattern current for new installs / upgrades).
        // Prefer a new channel id on upgrades — Android won't update vibration on an existing channel.
        nm.deleteNotificationChannel("wa_support_alerts")
        val ch = NotificationChannel(
            CHANNEL_ID,
            "Support alerts",
            NotificationManager.IMPORTANCE_HIGH,
        ).apply {
            description = "New customer WhatsApp messages"
            enableVibration(true)
            vibrationPattern = longArrayOf(0, 250, 120, 250, 120, 400)
            enableLights(true)
            setShowBadge(true)
        }
        nm.createNotificationChannel(ch)
    }

    companion object {
        private const val CHANNEL_ID = "wa_support_alerts_v2"
    }
}
