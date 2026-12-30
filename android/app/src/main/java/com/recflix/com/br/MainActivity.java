package com.recflix.com.br;

import android.app.Activity;
import android.app.AlertDialog;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Context;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Insets;
import android.net.ConnectivityManager;
import android.net.Network;
import android.net.NetworkCapabilities;
import android.net.NetworkInfo;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.Manifest;
import android.os.Environment;
import android.os.Message;
import android.util.Log;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebResourceResponse;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;
import android.window.OnBackInvokedCallback;
import android.window.OnBackInvokedDispatcher;

import androidx.webkit.UserAgentMetadata;
import androidx.webkit.WebSettingsCompat;
import androidx.webkit.WebViewFeature;

import java.util.ArrayList;
import java.util.Collections;
import java.util.List;
import java.util.Locale;

public class MainActivity extends Activity {

    private static final String TAG = "RecflixWebView";
    private static final int REQUEST_FILE_CHOOSER = 1001;
    private static final String SITE_HOST = Uri.parse(BuildConfig.SITE_URL).getHost();

    private WebView webView;
    private ProgressBar progressBar;
    private View errorView;
    private TextView errorText;
    private FrameLayout fullscreenContainer;
    private View customView;
    private WebChromeClient.CustomViewCallback customViewCallback;
    private AlertDialog popupDialog;
    private ValueCallback<Uri[]> filePathCallback;
    private OnBackInvokedCallback backCallback;
    private long lastBackPress;
    private boolean mainFrameFailed;
    private String fcmToken;
    private String pendingRoute;
    private long lastTokenSync;
    private boolean googleAuthRetried;
    private boolean oauthRecoveryInProgress;
    private boolean oauthInProgress;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_main);

        View root = findViewById(R.id.root);
        webView = findViewById(R.id.webview);
        progressBar = findViewById(R.id.progress);
        errorView = findViewById(R.id.error_view);
        errorText = findViewById(R.id.error_text);

        applyWindowInsets(root);
        configureSettings(webView);
        configureMainClients(webView);
        registerBackHandling();

        findViewById(R.id.retry_button).setOnClickListener(v -> loadSite());
        consumeRoute(getIntent());
        loadSite();
        requestNotificationPermission();
        registerPushToken();
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        consumeRoute(intent);
        if (pendingRoute != null) {
            applyPendingRoute();
        }
    }

    private void applyWindowInsets(View root) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            getWindow().setDecorFitsSystemWindows(false);
            root.setOnApplyWindowInsetsListener((v, insets) -> {
                Insets bars = insets.getInsets(android.view.WindowInsets.Type.systemBars());
                v.setPadding(bars.left, bars.top, bars.right, bars.bottom);
                return insets;
            });
        } else {
            root.setFitsSystemWindows(true);
        }
    }

    private void configureSettings(WebView target) {
        WebSettings settings = target.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setDatabaseEnabled(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(true);
        settings.setJavaScriptCanOpenWindowsAutomatically(true);
        settings.setMediaPlaybackRequiresUserGesture(false);
        settings.setUseWideViewPort(true);
        settings.setLoadWithOverviewMode(false);
        settings.setBuiltInZoomControls(false);
        settings.setDisplayZoomControls(false);
        settings.setSupportZoom(false);
        settings.setCacheMode(WebSettings.LOAD_DEFAULT);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE);
        settings.setGeolocationEnabled(false);

        // Faz o login Google/Facebook abrir dentro da WebView sem o bloqueio de
        // "navegador nao seguro" do Google por deteccao de WebView no User-Agent.
        settings.setUserAgentString(UserAgentPolicy.clean(settings.getUserAgentString()));
        applyWebViewDisguise(settings);

        CookieManager cookies = CookieManager.getInstance();
        cookies.setAcceptCookie(true);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
            cookies.setAcceptThirdPartyCookies(target, true);
        }
        if (BuildConfig.DEBUG) {
            WebView.setWebContentsDebuggingEnabled(true);
        }

        target.setHorizontalScrollBarEnabled(false);
        target.setVerticalScrollBarEnabled(false);
        target.setDownloadListener(this::handleDownload);
        // A pagina avisa quando o login termina para associar o token FCM ao usuario.
        target.addJavascriptInterface(new Object() {
            @JavascriptInterface
            public void syncPushToken() {
                runOnUiThread(() -> registerPushToken());
            }
        }, "RecflixNative");
    }

    /**
     * Alem do User-Agent, o Google checa Client Hints ("Android WebView") e o
     * header X-Requested-With enviado pela WebView com o pacote do app.
     */
    private void applyWebViewDisguise(WebSettings settings) {
        try {
            if (WebViewFeature.isFeatureSupported(WebViewFeature.USER_AGENT_METADATA)) {
                UserAgentMetadata metadata = WebSettingsCompat.getUserAgentMetadata(settings);
                if (metadata != null && metadata.getBrandVersionList() != null) {
                    List<UserAgentMetadata.BrandVersion> brands = new ArrayList<>();
                    for (UserAgentMetadata.BrandVersion bv : metadata.getBrandVersionList()) {
                        String brand = bv.getBrand();
                        if (brand != null && brand.toLowerCase(Locale.ROOT).contains("webview")) {
                            brand = "Google Chrome";
                        }
                        brands.add(new UserAgentMetadata.BrandVersion.Builder(bv)
                                .setBrand(brand)
                                .build());
                    }
                    UserAgentMetadata cleaned = new UserAgentMetadata.Builder(metadata)
                            .setBrandVersionList(brands)
                            .build();
                    WebSettingsCompat.setUserAgentMetadata(settings, cleaned);
                }
            }
            if (WebViewFeature.isFeatureSupported(WebViewFeature.REQUESTED_WITH_HEADER_ALLOW_LIST)) {
                WebSettingsCompat.setRequestedWithHeaderOriginAllowList(settings, Collections.emptySet());
            }
        } catch (Exception e) {
            Log.w(TAG, "Falha ao ajustar identificacao da WebView", e);
        }
    }

    private void configureMainClients(WebView target) {
        target.getSettings().setSupportMultipleWindows(true);

        target.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                // Permite iframes/subframes de terceiros (ex.: banner Adsterra) carregarem
                // dentro da pagina; a politica de links externos se aplica ao frame principal.
                if (!request.isForMainFrame()) {
                    return false;
                }
                return handleUrl(request.getUrl().toString());
            }

            @SuppressWarnings("deprecation")
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, String url) {
                return handleUrl(url);
            }

            @Override
            public void onPageStarted(WebView view, String url, android.graphics.Bitmap favicon) {
                mainFrameFailed = false;
                if (oauthRecoveryInProgress) {
                    oauthRecoveryInProgress = false;
                } else if (isOAuthStart(url, "/auth/google/start")) {
                    googleAuthRetried = false;
                }
                if (isSiteUrl(url) && !isAuthPath(url)) {
                    oauthInProgress = false;
                }
                hideError();
                progressBar.setProgress(0);
                progressBar.setVisibility(View.VISIBLE);
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                progressBar.setVisibility(View.GONE);
                if (!mainFrameFailed) {
                    hideError();
                }
                if (url != null && url.startsWith(BuildConfig.SITE_URL)) {
                    applyPendingRoute();
                    syncTokenToWeb();
                }
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    showError(getString(R.string.error_load));
                }
            }

            @SuppressWarnings("deprecation")
            @Override
            public void onReceivedError(WebView view, int errorCode, String description, String failingUrl) {
                if (failingUrl != null && failingUrl.equals(view.getUrl())) {
                    showError(getString(R.string.error_load));
                }
            }

            @Override
            public void onReceivedHttpError(WebView view, WebResourceRequest request, WebResourceResponse response) {
                if (!request.isForMainFrame() || response.getStatusCode() < 400) {
                    return;
                }
                // O Google pode devolver 404/400 quando a sessao OAuth guardada no WebView
                // esta antiga ou aponta para o consentimento legado (desativado). Limpa os
                // cookies do Google e reinicia o fluxo uma vez, com estado novo.
                Uri failing = request.getUrl();
                String host = failing == null || failing.getHost() == null ? "" : failing.getHost().toLowerCase(Locale.ROOT);
                boolean googleAuthPage = host.equals("accounts.google.com")
                        || host.endsWith(".accounts.google.com")
                        || host.equals("accounts.google.com.br")
                        || (host.equals(SITE_HOST) && failing.getPath() != null
                                && failing.getPath().startsWith("/auth/google/"));
                int status = response.getStatusCode();
                boolean oauthBroken = (status == 404 || status == 400) && googleAuthPage;
                Log.w(TAG, "HTTP " + status + " main frame: " + failing
                        + " googleAuth=" + googleAuthPage + " retried=" + googleAuthRetried);
                if (oauthBroken && !googleAuthRetried) {
                    googleAuthRetried = true;
                    oauthRecoveryInProgress = true;
                    clearOAuthCookies(true);
                    // loadUrl sincrono dentro de onReceivedHttpError e ignorado pelo WebView
                    // enquanto a navegacao atual ainda esta sendo concluida.
                    final WebView targetView = view;
                    view.post(() -> targetView.loadUrl(BuildConfig.SITE_URL + "/auth/google/start?mode=login"));
                    return;
                }
                showError(getString(R.string.error_http));
            }
        });

        target.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onProgressChanged(WebView view, int newProgress) {
                progressBar.setProgress(newProgress);
                progressBar.setVisibility(newProgress >= 100 ? View.GONE : View.VISIBLE);
            }

            @Override
            public boolean onCreateWindow(WebView view, boolean isDialog, boolean isUserGesture, Message resultMsg) {
                return openPopup(resultMsg);
            }

            @Override
            public void onShowCustomView(View view, CustomViewCallback callback) {
                enterFullscreen(view, callback);
            }

            @Override
            public void onHideCustomView() {
                exitFullscreen();
            }

            @Override
            public boolean onShowFileChooser(WebView webView, ValueCallback<Uri[]> callback,
                                             FileChooserParams fileChooserParams) {
                return chooseFile(callback);
            }
        });
    }

    private boolean handleUrl(String url) {
        UrlPolicy.Decision decision = UrlPolicy.decide(url, SITE_HOST);
        if (decision == UrlPolicy.Decision.IN_APP) {
            // Cada inicio de login social comeca com estado OAuth limpo no WebView,
            // evitando sessoes antigas do Google/Facebook que geram erro 404/400.
            if (isOAuthStart(url, "/auth/google/start")) {
                googleAuthRetried = false;
                oauthRecoveryInProgress = false;
                oauthInProgress = true;
                clearOAuthCookies(true);
            } else if (isOAuthStart(url, "/auth/facebook/start")) {
                oauthInProgress = true;
                clearOAuthCookies(false);
            } else if (isSiteUrl(url) && !isAuthPath(url)) {
                oauthInProgress = false;
            }
            return false;
        }
        // Enquanto o OAuth esta em andamento, nenhum redirecionamento http(s) pode
        // sair da WebView (ex.: www.google.com, signin.googleapis.com). Links
        // intent://, fb:// e outros schemes nativos continuam bloqueados.
        if (oauthInProgress && isHttpUrl(url)) {
            Log.d(TAG, "OAuth mantido na WebView: " + url);
            return false;
        }
        if (decision == UrlPolicy.Decision.EXTERNAL_APP) {
            openExternal(url);
            return true;
        }
        Log.w(TAG, "Blocked URL: " + url);
        return true;
    }

    private boolean isHttpUrl(String url) {
        if (url == null) {
            return false;
        }
        String normalized = url.toLowerCase(Locale.ROOT);
        return normalized.startsWith("https://") || normalized.startsWith("http://");
    }

    private boolean isSiteUrl(String url) {
        if (url == null) {
            return false;
        }
        try {
            return SITE_HOST.equalsIgnoreCase(Uri.parse(url).getHost());
        } catch (Exception e) {
            return false;
        }
    }

    private boolean isAuthPath(String url) {
        if (url == null) {
            return false;
        }
        try {
            String path = Uri.parse(url).getPath();
            return path != null && path.startsWith("/auth/");
        } catch (Exception e) {
            return false;
        }
    }

    private boolean isOAuthStart(String url, String path) {
        if (url == null) {
            return false;
        }
        try {
            Uri uri = Uri.parse(url);
            String host = uri.getHost();
            String uriPath = uri.getPath();
            return SITE_HOST.equalsIgnoreCase(host)
                    && uriPath != null
                    && (uriPath.equals(path) || uriPath.equals(path + "/"));
        } catch (Exception e) {
            return false;
        }
    }

    /** Remove apenas cookies do provedor social, preservando a sessao do Recflix. */
    private void clearOAuthCookies(boolean google) {
        try {
            CookieManager cookies = CookieManager.getInstance();
            String[] domains = google
                    ? new String[]{"accounts.google.com", "accounts.google.com.br",
                            "google.com", "google.com.br"}
                    : new String[]{"facebook.com", "m.facebook.com"};
            for (String domain : domains) {
                removeDomainCookies(cookies, domain);
            }
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
                cookies.flush();
            }
        } catch (Exception e) {
            Log.w(TAG, "Falha ao limpar cookies OAuth", e);
        }
    }

    private void removeDomainCookies(CookieManager cookies, String domain) {
        String url = "https://" + domain;
        String header = cookies.getCookie(url);
        if (header == null || header.trim().isEmpty()) {
            return;
        }
        for (String part : header.split(";")) {
            String pair = part.trim();
            int eq = pair.indexOf('=');
            if (eq <= 0) {
                continue;
            }
            String name = pair.substring(0, eq).trim();
            String expired = name + "=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/";
            // Cookies com prefixo __Host- (ex.: __Host-GAPS, usado pelo Google OAuth)
            // exigem ausencia de Domain; com Domain o Chromium rejeita a expiracao.
            if (name.startsWith("__Host-")) {
                cookies.setCookie(url, expired + "; Secure");
                continue;
            }
            cookies.setCookie(url, expired + "; Domain=" + domain);
            cookies.setCookie(url, expired + "; Domain=." + domain);
        }
    }

    /**
     * Pop-ups (window.open / anuncios) de http(s) externos carregam no proprio pop-up WebView.
     * Isso evita bloquear criativos/redirecionamentos de anuncios que saem do dominio do app.
     */
    private boolean handlePopupUrl(String url) {
        UrlPolicy.Decision decision = UrlPolicy.decide(url, SITE_HOST);
        if (decision == UrlPolicy.Decision.IN_APP || decision == UrlPolicy.Decision.EXTERNAL_APP) {
            String scheme = Uri.parse(url).getScheme();
            String normalized = scheme == null ? "" : scheme.toLowerCase(Locale.ROOT);
            if ("http".equals(normalized) || "https".equals(normalized)) {
                return false;
            }
            if (oauthInProgress) {
                Log.w(TAG, "Blocked popup URL during OAuth: " + url);
                return true;
            }
            openExternal(url);
            return true;
        }
        Log.w(TAG, "Blocked popup URL: " + url);
        return true;
    }

    private void openExternal(String url) {
        try {
            Uri uri = Uri.parse(url);
            String scheme = uri.getScheme() == null ? "" : uri.getScheme().toLowerCase(Locale.ROOT);
            Intent intent;
            if ("tel".equals(scheme)) {
                intent = new Intent(Intent.ACTION_DIAL, uri);
            } else if ("mailto".equals(scheme)) {
                intent = new Intent(Intent.ACTION_SENDTO, uri);
            } else {
                intent = new Intent(Intent.ACTION_VIEW, uri);
            }
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            startActivity(intent);
        } catch (ActivityNotFoundException e) {
            Toast.makeText(this, R.string.external_open_error, Toast.LENGTH_SHORT).show();
        }
    }

    private boolean openPopup(Message resultMsg) {
        WebView popup = new WebView(this);
        configureSettings(popup);
        popup.getSettings().setSupportMultipleWindows(false);
        popup.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (!request.isForMainFrame()) {
                    return false;
                }
                return handlePopupUrl(request.getUrl().toString());
            }

            @SuppressWarnings("deprecation")
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, String url) {
                return handlePopupUrl(url);
            }
        });
        popup.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onCloseWindow(WebView view) {
                if (popupDialog != null) {
                    popupDialog.dismiss();
                }
            }

            @Override
            public boolean onShowFileChooser(WebView webView, ValueCallback<Uri[]> callback,
                                             FileChooserParams fileChooserParams) {
                return chooseFile(callback);
            }
        });

        FrameLayout container = new FrameLayout(this);
        container.addView(popup, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setView(container)
                .setCancelable(true)
                .create();
        dialog.setOnDismissListener(d -> {
            popupDialog = null;
            popup.destroy();
        });
        popupDialog = dialog;
        dialog.show();
        if (dialog.getWindow() != null) {
            dialog.getWindow().setLayout(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT);
        }

        WebView.WebViewTransport transport = (WebView.WebViewTransport) resultMsg.obj;
        transport.setWebView(popup);
        resultMsg.sendToTarget();
        return true;
    }

    private boolean chooseFile(ValueCallback<Uri[]> callback) {
        filePathCallback = callback;
        Intent picker = new Intent(Intent.ACTION_GET_CONTENT);
        picker.setType("*/*");
        picker.addCategory(Intent.CATEGORY_OPENABLE);
        picker.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);
        try {
            startActivityForResult(Intent.createChooser(picker, getString(R.string.file_chooser_title)),
                    REQUEST_FILE_CHOOSER);
        } catch (ActivityNotFoundException e) {
            callback.onReceiveValue(null);
            filePathCallback = null;
        }
        return true;
    }

    @Override
    @SuppressWarnings("deprecation")
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != REQUEST_FILE_CHOOSER || filePathCallback == null) {
            return;
        }
        Uri[] results = null;
        if (resultCode == RESULT_OK && data != null) {
            ClipData clip = data.getClipData();
            if (clip != null) {
                results = new Uri[clip.getItemCount()];
                for (int i = 0; i < clip.getItemCount(); i++) {
                    results[i] = clip.getItemAt(i).getUri();
                }
            } else if (data.getData() != null) {
                results = new Uri[]{data.getData()};
            }
        }
        filePathCallback.onReceiveValue(results);
        filePathCallback = null;
    }

    private void handleDownload(String url, String userAgent, String contentDisposition,
                                String mimeType, long contentLength) {
        try {
            String fileName = URLUtil.guessFileName(url, contentDisposition, mimeType);
            DownloadManager.Request request = new DownloadManager.Request(Uri.parse(url));
            String cookie = CookieManager.getInstance().getCookie(url);
            if (cookie != null) {
                request.addRequestHeader("Cookie", cookie);
            }
            if (userAgent != null) {
                request.addRequestHeader("User-Agent", userAgent);
            }
            request.setMimeType(mimeType == null ? "*/*" : mimeType);
            request.setTitle(fileName);
            request.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            request.setDestinationInExternalFilesDir(this, Environment.DIRECTORY_DOWNLOADS, fileName);

            DownloadManager manager = (DownloadManager) getSystemService(Context.DOWNLOAD_SERVICE);
            if (manager != null) {
                manager.enqueue(request);
                Toast.makeText(this, R.string.download_started, Toast.LENGTH_SHORT).show();
            }
        } catch (Exception e) {
            Log.e(TAG, "Download failed", e);
            Toast.makeText(this, R.string.error_load, Toast.LENGTH_SHORT).show();
        }
    }

    private void requestNotificationPermission() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != android.content.pm.PackageManager.PERMISSION_GRANTED) {
                requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, 2001);
            }
        }
    }

    private void registerPushToken() {
        com.google.firebase.messaging.FirebaseMessaging.getInstance().getToken()
                .addOnCompleteListener(task -> {
                    if (task.isSuccessful() && task.getResult() != null) {
                        fcmToken = task.getResult();
                        RecflixFirebaseMessagingService.registerToken(getApplicationContext(), fcmToken);
                    }
                });
    }

    /** Extrai apenas rotas internas (#/...) enviadas pelo clique na notificacao. */
    private void consumeRoute(Intent intent) {
        if (intent == null) {
            return;
        }
        String link = intent.getStringExtra("route");
        if (link == null || link.isEmpty()) {
            return;
        }
        int index = link.indexOf("#/");
        if (index >= 0) {
            pendingRoute = link.substring(index);
        }
    }

    private void applyPendingRoute() {
        if (pendingRoute == null || webView.getUrl() == null) {
            return;
        }
        if (!webView.getUrl().startsWith(BuildConfig.SITE_URL)) {
            return;
        }
        String route = pendingRoute;
        pendingRoute = null;
        webView.evaluateJavascript("try{window.location.hash=" + jsString(route) + ";}catch(e){}", null);
    }

    /** Registra novamente pelo JS da pagina para atualizar usuario/perfil apos o login. */
    private void syncTokenToWeb() {
        if (fcmToken == null || System.currentTimeMillis() - lastTokenSync < 30000) {
            return;
        }
        lastTokenSync = System.currentTimeMillis();
        String js = "try{fetch('/api.php?action=push/register',{method:'POST',credentials:'same-origin',"
                + "headers:{'Content-Type':'application/json'},body:JSON.stringify({token:"
                + jsString(fcmToken) + ",platform:'android',app_version:"
                + jsString(BuildConfig.VERSION_NAME) + "})}).catch(function(){});}catch(e){}";
        webView.evaluateJavascript(js, null);
    }

    private static String jsString(String value) {
        String safe = value == null ? "" : value;
        return "\"" + safe.replace("\\", "\\\\")
                .replace("\"", "\\\"")
                .replace("\n", "\\n")
                .replace("\r", "\\r") + "\"";
    }

    private void loadSite() {
        googleAuthRetried = false;
        oauthRecoveryInProgress = false;
        oauthInProgress = false;
        hideError();
        progressBar.setProgress(0);
        progressBar.setVisibility(View.VISIBLE);
        if (!isOnline()) {
            showError(getString(R.string.error_offline));
            return;
        }
        webView.loadUrl(BuildConfig.SITE_URL);
    }

    private boolean isOnline() {
        ConnectivityManager manager = (ConnectivityManager) getSystemService(Context.CONNECTIVITY_SERVICE);
        if (manager == null) {
            return false;
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            Network network = manager.getActiveNetwork();
            if (network == null) {
                return false;
            }
            NetworkCapabilities capabilities = manager.getNetworkCapabilities(network);
            return capabilities != null
                    && (capabilities.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED)
                    || capabilities.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET));
        }
        NetworkInfo info = manager.getActiveNetworkInfo();
        return info != null && info.isConnected();
    }

    private void showError(String message) {
        mainFrameFailed = true;
        errorText.setText(message);
        errorView.setVisibility(View.VISIBLE);
        progressBar.setVisibility(View.GONE);
    }

    private void hideError() {
        mainFrameFailed = false;
        errorView.setVisibility(View.GONE);
    }

    private void enterFullscreen(View view, WebChromeClient.CustomViewCallback callback) {
        exitFullscreen();
        customView = view;
        customViewCallback = callback;
        fullscreenContainer = new FrameLayout(this);
        fullscreenContainer.setBackgroundColor(Color.BLACK);
        fullscreenContainer.addView(view, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        ViewGroup decor = (ViewGroup) getWindow().getDecorView();
        decor.addView(fullscreenContainer, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        hideSystemBars();
    }

    private void exitFullscreen() {
        if (customViewCallback != null) {
            try {
                customViewCallback.onCustomViewHidden();
            } catch (Exception ignored) {
                // Callback may already be gone after configuration changes.
            }
            customViewCallback = null;
        }
        if (fullscreenContainer != null) {
            ViewGroup decor = (ViewGroup) getWindow().getDecorView();
            decor.removeView(fullscreenContainer);
            fullscreenContainer = null;
        }
        if (customView != null) {
            customView = null;
            showSystemBars();
        }
    }

    private void hideSystemBars() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            android.view.WindowInsetsController controller = getWindow().getInsetsController();
            if (controller != null) {
                controller.hide(android.view.WindowInsets.Type.systemBars());
            }
        } else {
            getWindow().getDecorView().setSystemUiVisibility(
                    View.SYSTEM_UI_FLAG_FULLSCREEN
                            | View.SYSTEM_UI_FLAG_HIDE_NAVIGATION
                            | View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY);
        }
    }

    private void showSystemBars() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            android.view.WindowInsetsController controller = getWindow().getInsetsController();
            if (controller != null) {
                controller.show(android.view.WindowInsets.Type.systemBars());
            }
        } else {
            getWindow().getDecorView().setSystemUiVisibility(0);
        }
    }

    @Override
    public void onWindowFocusChanged(boolean hasFocus) {
        super.onWindowFocusChanged(hasFocus);
        if (hasFocus && customView != null) {
            hideSystemBars();
        }
    }

    private void registerBackHandling() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            backCallback = this::handleBack;
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(
                    OnBackInvokedDispatcher.PRIORITY_DEFAULT, backCallback);
        }
    }

    private void handleBack() {
        if (customView != null) {
            exitFullscreen();
            return;
        }
        if (popupDialog != null && popupDialog.isShowing()) {
            popupDialog.dismiss();
            return;
        }
        if (webView.canGoBack()) {
            webView.goBack();
            return;
        }
        long now = System.currentTimeMillis();
        if (now - lastBackPress < 2000) {
            finish();
        } else {
            lastBackPress = now;
            Toast.makeText(this, R.string.exit_toast, Toast.LENGTH_SHORT).show();
        }
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        // On Android 13+ the OnBackInvokedCallback above handles this.
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU) {
            handleBack();
            return;
        }
        super.onBackPressed();
    }

    @Override
    protected void onDestroy() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU && backCallback != null) {
            getOnBackInvokedDispatcher().unregisterOnBackInvokedCallback(backCallback);
        }
        if (popupDialog != null && popupDialog.isShowing()) {
            popupDialog.dismiss();
        }
        super.onDestroy();
    }
}
