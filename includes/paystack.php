<?php
/**
 * TUNEDIK — Paystack Payment Gateway Integration
 */

/**
 * Initialize a Paystack transaction.
 * Returns ['ok' => true, 'authorization_url' => '...', 'reference' => '...']
 * or      ['ok' => false, 'error' => '...']
 */
function paystackInitialize(string $email, float $amountNaira, string $reference, string $callbackUrl): array
{
    $secretKey = getSetting('paystack_secret_key');

    if (empty($secretKey)) {
        return ['ok' => false, 'error' => 'Paystack secret key is not configured.'];
    }

    $amountKobo = (int)round($amountNaira * 100);

    $payload = json_encode([
        'email'        => $email,
        'amount'       => $amountKobo,
        'reference'    => $reference,
        'callback_url' => $callbackUrl,
        'currency'     => 'NGN',
    ]);

    $ch = curl_init('https://api.paystack.co/transaction/initialize');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $secretKey,
            'Content-Type: application/json',
            'Cache-Control: no-cache',
        ],
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        return ['ok' => false, 'error' => 'Network error: ' . $curlErr];
    }

    $body = json_decode($response, true);

    if ($httpCode !== 200 || empty($body['status'])) {
        $msg = $body['message'] ?? 'Paystack initialization failed.';
        return ['ok' => false, 'error' => $msg];
    }

    return [
        'ok'                => true,
        'authorization_url' => $body['data']['authorization_url'],
        'reference'         => $body['data']['reference'],
    ];
}

/**
 * Verify a Paystack transaction by reference.
 * Returns ['ok' => true, 'amount' => float, 'email' => string]
 * or      ['ok' => false, 'error' => '...']
 */
function paystackVerify(string $reference): array
{
    $secretKey = getSetting('paystack_secret_key');

    if (empty($secretKey)) {
        return ['ok' => false, 'error' => 'Paystack secret key is not configured.'];
    }

    $url = 'https://api.paystack.co/transaction/verify/' . rawurlencode($reference);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $secretKey,
            'Cache-Control: no-cache',
        ],
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        return ['ok' => false, 'error' => 'Network error: ' . $curlErr];
    }

    $body = json_decode($response, true);

    if ($httpCode !== 200 || empty($body['status'])) {
        return ['ok' => false, 'error' => $body['message'] ?? 'Verification failed.'];
    }

    $data   = $body['data'];
    $status = $data['status'] ?? '';

    if ($status !== 'success') {
        return ['ok' => false, 'error' => 'Transaction status: ' . $status];
    }

    return [
        'ok'     => true,
        'amount' => (float)($data['amount'] / 100),   // convert kobo → naira
        'email'  => $data['customer']['email'] ?? '',
        'data'   => $data,
    ];
}
