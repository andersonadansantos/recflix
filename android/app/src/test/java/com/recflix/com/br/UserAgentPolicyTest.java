package com.recflix.com.br;

import org.junit.Test;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;

public class UserAgentPolicyTest {

    @Test
    public void removesWebViewMarkersButKeepsAndroidChrome() {
        String raw = "Mozilla/5.0 (Linux; Android 13; SM-G991B Build/TP1A.220624.014; wv) "
                + "AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/120.0.6099.43 Mobile Safari/537.36";
        String cleaned = UserAgentPolicy.clean(raw);
        assertEquals(
                "Mozilla/5.0 (Linux; Android 13; SM-G991B Build/TP1A.220624.014) "
                        + "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.43 Mobile Safari/537.36",
                cleaned);
        assertFalse(cleaned.contains("wv"));
        assertFalse(cleaned.contains("Version/4.0"));
        assertTrue(cleaned.contains("Android 13"));
        assertTrue(cleaned.contains("Chrome/120.0.6099.43"));
    }

    @Test
    public void handlesCompactAndMissingMarkers() {
        assertEquals("Mozilla/5.0 Chrome/120 Mobile", UserAgentPolicy.clean("Mozilla/5.0;wv Version/4.0 Chrome/120 Mobile"));
        assertEquals("Mozilla/5.0 Chrome/120", UserAgentPolicy.clean("Mozilla/5.0 Chrome/120"));
        assertEquals("", UserAgentPolicy.clean(""));
        assertNull(UserAgentPolicy.clean(null));
    }
}
