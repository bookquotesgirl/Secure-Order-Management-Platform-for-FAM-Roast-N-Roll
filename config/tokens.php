<?php

/**
 * Opaque access + refresh token settings (requirement 1.4).
 *
 * access_ttl_minutes   short-lived access token
 * refresh_ttl_minutes  ABSOLUTE session lifetime: rotation never extends it
 * idle_minutes         no activity for this long ends the session (idle timeout)
 * reuse_grace_seconds  a just-rotated refresh token replayed inside this window is treated as a
 *                      parallel request (benign); after it, replay means theft and revokes the family
 */
return [
    'access_ttl_minutes' => (int) env('TOKEN_ACCESS_TTL', 15),
    'refresh_ttl_minutes' => (int) env('TOKEN_REFRESH_TTL', 480),
    'idle_minutes' => (int) env('TOKEN_IDLE_MINUTES', 30),
    'reuse_grace_seconds' => (int) env('TOKEN_REUSE_GRACE', 10),

    'cookie_access' => 'fam_at',
    'cookie_refresh' => 'fam_rt',
];
