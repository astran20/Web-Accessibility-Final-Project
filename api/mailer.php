<?php
/*
 mailer.php
 Sends the booking confirmation email over SMTP (Gmail by default). It logs in either with
 a Google OAuth token (SMTP_AUTH=xoauth2, no app password needed) or a password (SMTP_PASS).

 The login lives in a .env file in the project root, which is gitignored so it never
 gets pushed. Copy .env.example to .env and fill it in. With no .env, nothing is sent
 and bookings work exactly as before.

 By Charlie Gray - RETHREAD, SCU CSEN 163
*/

// DESC: Reads KEY=value lines from the project's .env file once
// RET: settings array (empty when there is no .env)
function mailSettings(): array {
    static $settings = null;
    if ($settings !== null) return $settings;

    $settings = [];
    $file = getenv("RETHREAD_ENV_FILE") ?: __DIR__ . "/../.env";
    if (!is_readable($file)) return $settings;

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === "" || $line[0] === "#" || !str_contains($line, "=")) continue;
        [$key, $value] = array_map("trim", explode("=", $line, 2));
        // Allow optional quotes around the value
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $settings[$key] = $value;
    }
    return $settings;
}

function mailEnabled(): bool {
    if (getenv("RETHREAD_MAIL") === "off") return false; // the test suite turns sending off
    $s = mailSettings();
    $has = fn(string ...$keys) => count(array_filter($keys, fn($k) => ($s[$k] ?? "") === "")) === 0;
    return usesOAuth()
        ? $has("SMTP_USER", "GOOGLE_CLIENT_ID", "GOOGLE_CLIENT_SECRET", "GOOGLE_REFRESH_TOKEN")
        : $has("SMTP_USER", "SMTP_PASS");
}

function usesOAuth(): bool {
    return strtolower(mailSettings()["SMTP_AUTH"] ?? "") === "xoauth2";
}

// DESC: Counts sends per day so a public form can't be used to flood people from this account
// RET: true if another email may go out today (and counts it)
function takeDailyMailSlot(): bool {
    $limit = (int)(mailSettings()["MAIL_DAILY_LIMIT"] ?? 25);
    $file = dirname(DATABASE_FILE_PATH) . "/mail-count.json";
    $handle = @fopen($file, "c+");
    if (!$handle) return false;
    flock($handle, LOCK_EX);
    $data = json_decode(stream_get_contents($handle), true) ?: [];
    $today = date("Y-m-d");
    $count = ($data["date"] ?? "") === $today ? (int)$data["count"] : 0;
    $allowed = $count < $limit;
    if ($allowed) {
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode(["date" => $today, "count" => $count + 1]));
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return $allowed;
}

// DESC: Writes the confirmation email for a booking
// REQ: $booking - formatBooking() output; $code - the plain confirmation code
// RET: [subject, body]
function bookingConfirmationEmail(array $booking, string $code): array {
    $store = $booking["store"];
    $subject = "Your try-on is confirmed: " . $booking["date_label"] . " at " . $booking["time_label"];
    $body = "Hi " . $booking["name"] . ",\n\n"
          . "Your try-on appointment at " . $store["name"] . " is booked for "
          . $booking["date_label"] . " at " . $booking["time_label"] . ".\n\n"
          . "Location: " . $store["name"] . ", " . $store["address"] . ", " . $store["city"] . "\n"
          . "Confirmation code: " . $code . "\n\n"
          . "Please show this code when you arrive. To change or cancel, reply to this email.\n\n"
          . "RETHREAD\n\n"
          . "DEMO EMAIL, FOR DEMO PURPOSES ONLY\n";
    return [$subject, $body];
}

// DESC: Emails the shopper their confirmation. Never throws: a failed send must not fail the booking.
// RET: true if the SMTP server accepted the message
function sendBookingConfirmation(array $booking, string $code): bool {
    if (!mailEnabled() || !takeDailyMailSlot()) return false;
    [$subject, $body] = bookingConfirmationEmail($booking, $code);
    try {
        smtpSend($booking["email"], $subject, $body);
        return true;
    } catch (Throwable $e) {
        error_log("[RETHREAD mail] " . $e->getMessage());
        return false;
    }
}

// ---------- Message ----------

// DESC: Builds a plain-text RFC 5322 message with CRLF line endings
function buildMessage(string $from, string $fromName, string $to, string $subject, string $body, ?string $cc = null): string {
    $domain = substr(strrchr($from, "@"), 1) ?: "localhost";
    $headers = [
        "Date: " . date(DATE_RFC2822),
        "From: " . mb_encode_mimeheader($fromName, "UTF-8") . " <$from>",
        "To: <$to>",
        ...($cc ? ["Cc: <$cc>"] : []),
        "Subject: " . mb_encode_mimeheader($subject, "UTF-8"),
        "Message-ID: <" . bin2hex(random_bytes(12)) . "@$domain>",
        "MIME-Version: 1.0",
        "Content-Type: text/plain; charset=UTF-8",
        "Content-Transfer-Encoding: quoted-printable",
    ];
    $encoded = quoted_printable_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $body)));
    return implode("\r\n", $headers) . "\r\n\r\n" . $encoded;
}

// ---------- Google OAuth ----------

// DESC: Trades the long-lived refresh token for a one-hour access token
// REQ: a refresh token whose grant includes https://mail.google.com/ (what Gmail SMTP requires)
function googleAccessToken(): string {
    $s = mailSettings();
    $token = httpPostJSON("https://oauth2.googleapis.com/token", http_build_query([
        "client_id"     => $s["GOOGLE_CLIENT_ID"],
        "client_secret" => $s["GOOGLE_CLIENT_SECRET"],
        "refresh_token" => $s["GOOGLE_REFRESH_TOKEN"],
        "grant_type"    => "refresh_token",
    ]), "application/x-www-form-urlencoded");
    if (empty($token["access_token"])) {
        throw new RuntimeException("Google token refresh failed: " . ($token["error"] ?? "no access_token"));
    }
    return $token["access_token"];
}

// DESC: POSTs with PHP streams (no curl extension needed) and decodes the JSON reply
function httpPostJSON(string $url, string $content, string $type): array {
    $headers = "Content-Type: $type\r\n";
    $context = stream_context_create(["http" => [
        "method" => "POST", "header" => $headers, "content" => $content,
        "timeout" => 15, "ignore_errors" => true, // read Google's error body instead of returning false
    ]]);
    $reply = @file_get_contents($url, false, $context);
    if ($reply === false) throw new RuntimeException("Can't reach $url");
    return json_decode($reply, true) ?: [];
}

// ---------- SMTP ----------

// DESC: Sends one plain-text email over SMTP with STARTTLS (port 587) or SSL (port 465)
// REQ: $to - an address already checked with FILTER_VALIDATE_EMAIL
function smtpSend(string $to, string $subject, string $body): void {
    $s = mailSettings();
    $host = $s["SMTP_HOST"] ?? "smtp.gmail.com";
    $port = (int)($s["SMTP_PORT"] ?? 587);
    $encryption = strtolower($s["SMTP_ENCRYPTION"] ?? ($port === 465 ? "ssl" : "tls"));
    $user = $s["SMTP_USER"];
    $from = $s["MAIL_FROM"] ?? $user;
    $fromName = $s["MAIL_FROM_NAME"] ?? "RETHREAD";
    // Optional copy of every confirmation, e.g. to the site owner. Skipped if it is the shopper.
    $cc = filter_var($s["MAIL_CC"] ?? "", FILTER_VALIDATE_EMAIL) ?: null;
    if ($cc !== null && strcasecmp($cc, $to) === 0) $cc = null;

    $remote = ($encryption === "ssl" ? "ssl://" : "tcp://") . "$host:$port";
    $socket = @stream_socket_client($remote, $errno, $errstr, 10);
    if (!$socket) throw new RuntimeException("Can't reach $remote: $errstr");
    stream_set_timeout($socket, 15);

    try {
        smtpExpect($socket, 220);
        $helo = gethostname() ?: "localhost";
        smtpCommand($socket, "EHLO $helo", 250);
        if ($encryption === "tls") {
            smtpCommand($socket, "STARTTLS", 220);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException("STARTTLS handshake failed");
            }
            smtpCommand($socket, "EHLO $helo", 250);
        }
        if (usesOAuth()) {
            $xoauth = base64_encode("user=$user\x01auth=Bearer " . googleAccessToken() . "\x01\x01");
            smtpCommand($socket, "AUTH XOAUTH2 $xoauth", 235, "AUTH XOAUTH2");
        } else {
            smtpCommand($socket, "AUTH LOGIN", 334);
            smtpCommand($socket, base64_encode($user), 334);
            smtpCommand($socket, base64_encode(str_replace(" ", "", $s["SMTP_PASS"])), 235, "[password]");
        }
        smtpCommand($socket, "MAIL FROM:<$from>", 250);
        smtpCommand($socket, "RCPT TO:<$to>", [250, 251]);
        if ($cc !== null) smtpCommand($socket, "RCPT TO:<$cc>", [250, 251]);
        smtpCommand($socket, "DATA", 354);

        $message = buildMessage($from, $fromName, $to, $subject, $body, $cc);
        // A line that is just "." would end the message early, so double any leading dot
        fwrite($socket, preg_replace('/^\./m', '..', $message) . "\r\n.\r\n");
        smtpExpect($socket, 250);
        smtpCommand($socket, "QUIT", 221);
    } finally {
        fclose($socket);
    }
}

function smtpCommand($socket, string $line, $expect, ?string $logAs = null): string {
    fwrite($socket, $line . "\r\n");
    return smtpExpect($socket, $expect, $logAs ?? $line);
}

// DESC: Reads a (possibly multi-line) SMTP reply and checks its status code
function smtpExpect($socket, $expect, string $after = "connect"): string {
    $reply = "";
    while (($line = fgets($socket, 1024)) !== false) {
        $reply .= $line;
        if (strlen($line) < 4 || $line[3] === " ") break;
    }
    $status = (int)substr($reply, 0, 3);
    if (!in_array($status, (array)$expect, true)) {
        // Don't log the AUTH steps' base64 contents
        $shown = str_starts_with($after, "AUTH") || preg_match('/^[A-Za-z0-9+\/=]+$/', $after) ? "[auth]" : $after;
        throw new RuntimeException("SMTP said " . trim($reply ?: "nothing") . " after $shown");
    }
    return $reply;
}
