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
