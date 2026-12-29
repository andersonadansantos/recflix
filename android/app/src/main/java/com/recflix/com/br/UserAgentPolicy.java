package com.recflix.com.br;

/**
 * Remove as marcas de WebView do User-Agent ("; wv" e "Version/4.0").
 * O Google bloqueia OAuth em WebViews ("disallowed_useragent") quando essas
 * marcas aparecem. Sem classes do Android para rodar em teste de unidade JVM.
 */
public final class UserAgentPolicy {

    private UserAgentPolicy() {
    }

    public static String clean(String rawUa) {
        if (rawUa == null || rawUa.isEmpty()) {
            return rawUa;
        }
        String cleaned = rawUa.replace("; wv", "").replace(";wv", "");
        cleaned = cleaned.replace("Version/4.0 ", "").replace("Version/4.0", "");
        return cleaned.trim();
    }
}
