<?php

// Configuration is local to the installation and excluded from version control.
function recaptchaConfig(): array {
    static $config;
    if ($config === null) {
        $path = __DIR__.'/recaptcha_local.php';
        $config = is_file($path) ? require $path : [];
    }
    return $config;
}

function recaptchaConfigured(): bool {
    $config = recaptchaConfig();
    return !empty($config['site_key']) && !empty($config['secret_key']) && !empty($config['hostname']);
}

// Return an existing modal-compatible error message, or an empty string on success.
function recaptchaError(): string {
    if (!recaptchaConfigured()) return 'Human verification is not configured. Please contact the hotel.';
    $token = authPost('g-recaptcha-response');
    if ($token === '' || strlen($token)>8192) return 'Complete the reCAPTCHA checkbox and try again.';
    $config = recaptchaConfig();
    if (!function_exists('curl_init')) return 'Human verification is temporarily unavailable. Please try again.';
    $curl = curl_init('https://www.google.com/recaptcha/api/siteverify');
    if ($curl === false) return 'Human verification is temporarily unavailable. Please try again.';
    try {
        curl_setopt_array($curl, [
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>http_build_query(['secret'=>$config['secret_key'],'response'=>$token]),
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_TIMEOUT=>10,
            CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_FOLLOWLOCATION=>false,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl,CURLINFO_HTTP_CODE);
        if (!is_string($body) || $status!==200) return 'Human verification is temporarily unavailable. Please try again.';
        $result = json_decode($body,true);
        if (($result['success']??false)===true && ($result['hostname']??null)===$config['hostname']) return '';
        return 'Human verification failed or expired. Complete the checkbox again.';
    } finally {
        curl_close($curl);
    }
}

function renderRecaptcha(): void {
    if (!recaptchaConfigured()) {
        echo '<p class="auth-recaptcha">Human verification setup is pending. Contact the hotel.</p>';
        return;
    }
    ?>
    <div class="auth-recaptcha">
        <div id="auth-recaptcha-widget" class="g-recaptcha" data-sitekey="<?= authEscape(recaptchaConfig()['site_key']) ?>"></div>
        <noscript>Enable JavaScript to complete human verification.</noscript>
    </div>
    <script>
        document.getElementById('auth-recaptcha-widget').dataset.theme =
            document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
    </script>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php
}
