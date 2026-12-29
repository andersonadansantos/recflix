package com.recflix.com.br;

import org.junit.Test;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

public class UrlPolicyTest {

    @Test
    public void siteUrlsStayInsideWebView() {
        assertEquals(UrlPolicy.Decision.IN_APP, UrlPolicy.decide("https://recflix.com.br"));
        assertEquals(UrlPolicy.Decision.IN_APP, UrlPolicy.decide("https://recflix.com.br/"));
        assertEquals(UrlPolicy.Decision.IN_APP, UrlPolicy.decide("https://www.recflix.com.br/admin"));
        assertEquals(UrlPolicy.Decision.IN_APP, UrlPolicy.decide("http://recflix.com.br/api.php?action=home"));
        assertTrue(UrlPolicy.shouldLoadInApp("https://recflix.com.br/filme/1#player"));
    }

    @Test
    public void configuredHostIsAllowedForLocalTests() {
        assertEquals(UrlPolicy.Decision.IN_APP,
                UrlPolicy.decide("http://10.0.2.2/recflix/", "10.0.2.2"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP,
                UrlPolicy.decide("http://10.0.2.2/recflix/"));
    }

    @Test
    public void externalHttpUrlsOpenOutside() {
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("https://google.com"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("https://recflix.com.br.evil.test/login"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("http://example.org/path"));
    }

    @Test
    public void googleAndFacebookOauthStayInsideWebView() {
        assertEquals(UrlPolicy.Decision.IN_APP,
                UrlPolicy.decide("https://accounts.google.com/o/oauth2/v2/auth?client_id=123&redirect_uri=https://recflix.com.br/auth/google/callback"));
        assertEquals(UrlPolicy.Decision.IN_APP,
                UrlPolicy.decide("https://accounts.google.com/v3/signin/identifier"));
        assertEquals(UrlPolicy.Decision.IN_APP,
                UrlPolicy.decide("https://accounts.google.com.br/o/oauth2/auth"));
        assertEquals(UrlPolicy.Decision.IN_APP,
                UrlPolicy.decide("https://www.facebook.com/v19.0/dialog/oauth?client_id=123"));
        assertEquals(UrlPolicy.Decision.IN_APP,
                UrlPolicy.decide("https://m.facebook.com/login.php?next=oauth"));
        assertEquals(UrlPolicy.Decision.IN_APP,
                UrlPolicy.decide("https://recflix.com.br/auth/google/callback?code=abc&state=xyz"));
    }

    @Test
    public void lookalikeOauthHostsStillOpenOutside() {
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("https://accounts.google.com.evil.test/login"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("https://evilaccounts.google.com/login"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("https://evilfacebook.com/login"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("https://facebook.com.evil.test/login"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("https://support.google.com/accounts"));
    }

    @Test
    public void nativeAppDeepLinkSchemesAreBlocked() {
        assertEquals(UrlPolicy.Decision.BLOCKED,
                UrlPolicy.decide("intent://accounts.google.com/?browser_fallback_url=https://evil.test#Intent;scheme=https;end"));
        assertEquals(UrlPolicy.Decision.BLOCKED, UrlPolicy.decide("fb://login"));
    }

    @Test
    public void phoneMailAndStoreLinksOpenOutside() {
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("tel:+5511999999999"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("mailto:contato@recflix.com.br"));
        assertEquals(UrlPolicy.Decision.EXTERNAL_APP, UrlPolicy.decide("market://details?id=com.recflix.com.br"));
    }

    @Test
    public void internalSchemesAreAllowed() {
        assertEquals(UrlPolicy.Decision.IN_APP, UrlPolicy.decide("about:blank"));
        assertEquals(UrlPolicy.Decision.IN_APP, UrlPolicy.decide("javascript:void(0)"));
        assertEquals(UrlPolicy.Decision.IN_APP, UrlPolicy.decide("data:text/html,ok"));
    }

    @Test
    public void unsafeOrInvalidUrlsAreBlocked() {
        assertEquals(UrlPolicy.Decision.BLOCKED, UrlPolicy.decide("file:///sdcard/secret.html"));
        assertEquals(UrlPolicy.Decision.BLOCKED, UrlPolicy.decide(""));
        assertEquals(UrlPolicy.Decision.BLOCKED, UrlPolicy.decide(null));
        assertEquals(UrlPolicy.Decision.BLOCKED, UrlPolicy.decide("http://"));
        assertFalse(UrlPolicy.shouldLoadInApp("file:///android_asset/index.html"));
    }
}
