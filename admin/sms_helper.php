<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function sendSMS($phone, $message) {
    $api_url = "https://akhp.top/api-send.php?" . http_build_query([
        "auth_key" => "jZlcZf3f1r7OYwY9qa5rgKq8Vn0CgHGbSy1DezenV",
        "number"   => $phone,
        "message"  => $message
    ]);

    $response = "";
    $error = "";
    $http = 0;

    for ($try = 1; $try <= 3; $try++) {
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Windows NT 10.0; Win64; x64)");
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Accept: application/json",
            "Connection: close",
            "Expect:"
        ]);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($http == 200 && !empty($response)) {
            break;
        }

        sleep(1);
    }

    file_put_contents(
        __DIR__ . "/sms_helper_debug.txt",
        "URL: " . $api_url . "\nHTTP: " . $http . "\nRESPONSE: " . $response . "\nERROR: " . $error . "\n\n",
        FILE_APPEND
    );

    return $response;
}

function sendPaymentSMS($phone, $message) {
    return sendSMS($phone, $message);
}
?>