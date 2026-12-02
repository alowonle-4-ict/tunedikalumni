<?php
/**
 * TUNEDIK — Google reCAPTCHA v2 Integration
 */

/** True when the admin has configured a reCAPTCHA site key + secret key. */
function recaptchaEnabled(): bool
{
    return getSetting('recaptcha_site_key') !== '' && getSetting('recaptcha_secret_key') !== '';
}

/**
 * Verify a reCAPTCHA response token against Google's siteverify endpoint.
 * Returns ['ok' => true] or ['ok' => false, 'error' => '...'].
 */
function recaptchaVerify(string $token, string $remoteIp): array
{
    $secretKey = getSetting('recaptcha_secret_key');

    if (empty($secretKey)) {
        return ['ok' => false, 'error' => 'reCAPTCHA secret key is not configured.'];
    }

    if ($token === '') {
        return ['ok' => false, 'error' => 'Please complete the CAPTCHA.'];
    }

    $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'secret'   => $secretKey,
            'response' => $token,
            'remoteip' => $remoteIp,
        ]),
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        return ['ok' => false, 'error' => 'Network error verifying CAPTCHA: ' . $curlErr];
    }

    $body = json_decode($response, true);

    if (empty($body['success'])) {
        return ['ok' => false, 'error' => 'CAPTCHA verification failed. Please try again.'];
    }

    return ['ok' => true];
}
