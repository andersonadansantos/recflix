package com.recflix.com.br;

import java.net.URI;
import java.net.URISyntaxException;
import java.util.Locale;

/**
 * Decide what the WebView should do with a requested URL.
 *
 * Kept free of Android framework classes so it can be unit tested on the JVM.
 */
public final class UrlPolicy {

    public static final String SITE_HOST = "recflix.com.br";

    /**
     * Dominios de login OAuth que precisam abrir dentro da WebView do app,
     * para o usuario nao ser jogado para o navegador ou para o app do Facebook.
     */
    private static final String[] OAUTH_HOSTS = {
            "accounts.google.com",
            "accounts.google.com.br",
            "facebook.com",
    };

    public enum Decision {
        /** Load inside the app WebView. */
        IN_APP,
        /** Hand over to an external application (browser, dialer, mail client). */
        EXTERNAL_APP,
        /** Do not open (unsafe or unsupported scheme). */
        BLOCKED
    }

    private UrlPolicy() {
    }

    public static Decision decide(String rawUrl) {
        return decide(rawUrl, SITE_HOST);
    }

    /**
     * Same policy, using the host of the configured site as the in-app host.
     * This keeps debug builds pointed at the local test server inside the WebView.
     */
    public static Decision decide(String rawUrl, String primaryHost) {
        if (rawUrl == null) {
            return Decision.BLOCKED;
        }
        String url = rawUrl.trim();
        if (url.isEmpty()) {
            return Decision.BLOCKED;
        }
        String allowedHost = primaryHost == null || primaryHost.trim().isEmpty()
                ? SITE_HOST
                : primaryHost.trim().toLowerCase(Locale.ROOT);

        try {
            URI uri = new URI(url);
            String scheme = uri.getScheme();
            if (scheme == null) {
                return Decision.BLOCKED;
            }
            String normalized = scheme.toLowerCase(Locale.ROOT);

            if ("http".equals(normalized) || "https".equals(normalized)) {
                String host = uri.getHost();
                if (host == null) {
                    return Decision.BLOCKED;
                }
                host = host.toLowerCase(Locale.ROOT);
                if (host.equals(allowedHost) || host.endsWith("." + allowedHost)) {
                    return Decision.IN_APP;
                }
                for (String oauthHost : OAUTH_HOSTS) {
                    if (host.equals(oauthHost) || host.endsWith("." + oauthHost)) {
                        return Decision.IN_APP;
                    }
                }
                return Decision.EXTERNAL_APP;
            }

            if ("tel".equals(normalized) || "sms".equals(normalized)
                    || "mailto".equals(normalized) || "market".equals(normalized)
                    || "geo".equals(normalized)) {
                return Decision.EXTERNAL_APP;
            }

            // intent:// (e schemes nativos como fb://) nao abrem fora do app:
            // o Google e o Facebook tentam abrir o app nativo durante o OAuth.
            if ("intent".equals(normalized)) {
                return Decision.BLOCKED;
            }

            if ("javascript".equals(normalized) || "about".equals(normalized)
                    || "data".equals(normalized) || "blob".equals(normalized)) {
                return Decision.IN_APP;
            }

            return Decision.BLOCKED;
        } catch (URISyntaxException e) {
            return Decision.BLOCKED;
        }
    }

    public static boolean shouldLoadInApp(String url) {
        return decide(url) == Decision.IN_APP;
    }
}
