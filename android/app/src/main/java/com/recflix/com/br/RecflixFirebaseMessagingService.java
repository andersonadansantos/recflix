package com.recflix.com.br;

import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.os.Build;
import android.os.Handler;
import android.os.Looper;
import android.util.Log;
import android.webkit.CookieManager;

import androidx.core.app.NotificationCompat;

import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;

import org.json.JSONObject;

import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

public class RecflixFirebaseMessagingService extends FirebaseMessagingService {

    private static final String TAG = "RecflixPush";
    private static final String CHANNEL_ID = "recflix_general";
    private static final String REGISTER_URL = BuildConfig.SITE_URL + "/api.php?action=push/register";

    @Override
    public void onNewToken(String token) {
        super.onNewToken(token);
        Log.d(TAG, "New FCM token received");
        registerToken(getApplicationContext(), token);
    }

    /** Registra o token no backend. Chamado tambem pela Activity ao abrir o app. */
    public static void registerToken(Context context, String token) {
        if (token == null || token.isEmpty()) {
            return;
        }
        new Thread(() -> {
            HttpURLConnection conn = null;
            try {
                URL url = new URL(REGISTER_URL);
                conn = (HttpURLConnection) url.openConnection();
                conn.setRequestMethod("POST");
                conn.setRequestProperty("Content-Type", "application/json; charset=utf-8");
                // Envia o cookie da WebView para associar o token ao usuario logado.
                String cookie = CookieManager.getInstance().getCookie(BuildConfig.SITE_URL);
                if (cookie != null && !cookie.isEmpty()) {
                    conn.setRequestProperty("Cookie", cookie);
                }
                conn.setDoOutput(true);
                conn.setConnectTimeout(15000);
                conn.setReadTimeout(15000);

                JSONObject json = new JSONObject();
                json.put("token", token);
                json.put("platform", "android");
                json.put("app_version", BuildConfig.VERSION_NAME);
                byte[] bytes = json.toString().getBytes(StandardCharsets.UTF_8);
                OutputStream os = conn.getOutputStream();
                os.write(bytes);
                os.close();

                int code = conn.getResponseCode();
                Log.d(TAG, "Register token response: " + code);
            } catch (Exception e) {
                Log.e(TAG, "Failed to register token", e);
            } finally {
                if (conn != null) {
                    conn.disconnect();
                }
            }
        }).start();
    }

    @Override
    public void onMessageReceived(RemoteMessage remoteMessage) {
        super.onMessageReceived(remoteMessage);
        String title = "RECFLIX";
        String body = "";
        if (remoteMessage.getNotification() != null) {
            if (remoteMessage.getNotification().getTitle() != null) {
                title = remoteMessage.getNotification().getTitle();
            }
            if (remoteMessage.getNotification().getBody() != null) {
                body = remoteMessage.getNotification().getBody();
            }
        }
        if (remoteMessage.getData().containsKey("title")) {
            title = remoteMessage.getData().get("title");
        }
        if (remoteMessage.getData().containsKey("body")) {
            body = remoteMessage.getData().get("body");
        }
        showNotification(title, body, remoteMessage.getData().get("link"), remoteMessage.getData().get("image"));
    }

    private void showNotification(String title, String body, String link, String imageUrl) {
        NotificationManager manager = (NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            NotificationChannel channel = new NotificationChannel(
                    CHANNEL_ID, "RECFLIX", NotificationManager.IMPORTANCE_DEFAULT);
            if (manager != null) {
                manager.createNotificationChannel(channel);
            }
        }

        Intent intent = new Intent(this, MainActivity.class);
        intent.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        if (link != null && !link.isEmpty()) {
            intent.putExtra("route", link);
        }
        int requestCode = (int) System.currentTimeMillis();
        PendingIntent pendingIntent = PendingIntent.getActivity(
                this, requestCode, intent,
                PendingIntent.FLAG_ONE_SHOT | PendingIntent.FLAG_IMMUTABLE);

        if (imageUrl == null || imageUrl.trim().isEmpty()) {
            notifyNow(manager, requestCode, title, body, pendingIntent, null);
            return;
        }

        // A capa vem de uma URL publica: baixa em segundo plano e so publica a
        // notificacao quando a imagem estiver pronta (ou se falhar).
        final String url = imageUrl.trim();
        new Thread(() -> {
            Bitmap bitmap = null;
            HttpURLConnection conn = null;
            try {
                conn = (HttpURLConnection) new URL(url).openConnection();
                conn.setDoInput(true);
                conn.setConnectTimeout(8000);
                conn.setReadTimeout(8000);
                try (InputStream in = conn.getInputStream()) {
                    bitmap = BitmapFactory.decodeStream(in);
                }
            } catch (Exception e) {
                Log.w(TAG, "Falha ao baixar capa do push: " + url, e);
            } finally {
                if (conn != null) {
                    conn.disconnect();
                }
            }
            final Bitmap cover = bitmap;
            new Handler(Looper.getMainLooper()).post(() ->
                    notifyNow(manager, requestCode, title, body, pendingIntent, cover));
        }, "recflix-push-cover").start();
    }

    private void notifyNow(NotificationManager manager, int id, String title, String body,
                           PendingIntent pendingIntent, Bitmap cover) {
        if (manager == null) {
            return;
        }
        NotificationCompat.Builder builder = new NotificationCompat.Builder(this, CHANNEL_ID)
                .setSmallIcon(R.mipmap.ic_launcher)
                .setContentTitle(title)
                .setContentText(body)
                .setAutoCancel(true)
                .setContentIntent(pendingIntent);
        if (cover != null) {
            builder.setLargeIcon(cover)
                    .setStyle(new NotificationCompat.BigPictureStyle()
                            .bigPicture(cover)
                            .bigLargeIcon((Bitmap) null));
        }
        manager.notify(id, builder.build());
    }
}
