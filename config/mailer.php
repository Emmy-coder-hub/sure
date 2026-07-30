<?php
class Mailer {
    private $smtp_host = 'smtp.gmail.com';
    private $smtp_port = 587;
    private $smtp_user = 'emmanueldukundegusenga@gmail.com';
    private $smtp_pass = 'qhew djyn nbei oxpy';
    private $from_email = 'emmanueldukundegusenga@gmail.com';
    private $from_name = 'Sure Engineering Group LTD';
    private $smtp = null;

    public function sendVerificationCode($to_email, $to_name, $code) {
        $subject = "Your Password Reset Verification Code";
        $body = $this->buildEmail($to_name, $code, "Password Reset Request", "You requested a password reset. Use the verification code below:");
        return $this->send($to_email, $subject, $body);
    }

    public function send2FACode($to_email, $to_name, $code) {
        $subject = "Your Login Verification Code - Sure Engineering Group LTD";
        $body = $this->buildEmail($to_name, $code, "Login Verification", "A new login was attempted on your account. Use the verification code below to complete your login:");
        return $this->send($to_email, $subject, $body);
    }

    private function buildEmail($name, $code, $title, $subtitle) {
        return "
        <!DOCTYPE html>
        <html>
        <head><meta charset='UTF-8'></head>
        <body style='margin:0;padding:0;background:#f4f6f9;font-family:Arial,sans-serif;'>
        <div style='max-width:480px;margin:40px auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,0.08);'>
            <div style='background:linear-gradient(135deg,#0f2b4a,#1a3f5c);padding:30px;text-align:center;'>
                <h1 style='color:#ffffff;margin:0;font-size:22px;'>Sure Engineering Group LTD</h1>
                <p style='color:#a0c4e8;margin:8px 0 0;font-size:13px;'>" . $title . "</p>
            </div>
            <div style='padding:35px 30px;text-align:center;'>
                <p style='color:#333;font-size:15px;margin:0 0 10px;'>Hello <strong>" . htmlspecialchars($name) . "</strong>,</p>
                <p style='color:#666;font-size:14px;margin:0 0 25px;'>" . $subtitle . "</p>
                <div style='background:#f0f5fb;border:2px dashed #0f2b4a;border-radius:10px;padding:18px;margin:0 0 25px;'>
                    <p style='color:#0f2b4a;font-size:32px;font-weight:bold;letter-spacing:8px;margin:0;font-family:monospace;'>" . $code . "</p>
                </div>
                <p style='color:#999;font-size:12px;margin:0 0 10px;'>This code expires in <strong>10 minutes</strong>.</p>
                <p style='color:#999;font-size:12px;margin:0;'>If you didn't request this, secure your account immediately.</p>
            </div>
            <div style='background:#f8f9fa;padding:18px;text-align:center;border-top:1px solid #eee;'>
                <p style='color:#aaa;font-size:11px;margin:0;'>&copy; " . date('Y') . " Sure Engineering Group LTD - Construction Management System</p>
            </div>
        </div>
        </body>
        </html>";
    }

    private function send($to_email, $subject, $body) {
        try {
            $this->connect();
            $this->ehlo();
            $this->starttls();
            $this->ehlo();
            $this->auth();
            $this->mailFrom($this->from_email);
            $this->rcptTo($to_email);
            $this->data();

            $headers = "MIME-Version: 1.0\r\n";
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            $headers .= "From: {$this->from_name} <{$this->from_email}>\r\n";
            $headers .= "Reply-To: {$this->from_email}\r\n";
            $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";

            $this->write("Subject: " . $subject);
            $this->write($headers);
            $this->write("");
            $this->write($body);
            $this->write(".");
            $this->readResponse();
            $this->quit();
            $this->disconnect();

            return true;
        } catch (Exception $e) {
            error_log("Mailer error: " . $e->getMessage());
            $this->disconnect();
            return false;
        }
    }

    private function connect() {
        $this->smtp = @fsockopen($this->smtp_host, $this->smtp_port, $errno, $errstr, 30);
        if (!$this->smtp) {
            throw new Exception("Connection failed: $errstr ($errno)");
        }
        stream_set_timeout($this->smtp, 30);
        stream_context_set_option($this->smtp, 'ssl', 'verify_peer', false);
        stream_context_set_option($this->smtp, 'ssl', 'verify_peer_name', false);
        stream_context_set_option($this->smtp, 'ssl', 'allow_self_signed', true);
        $this->readResponse();
    }

    private function ehlo() {
        $this->write("EHLO " . gethostname());
        $this->readResponse();
    }

    private function starttls() {
        $this->write("STARTTLS");
        $this->readResponse();
        $result = stream_socket_enable_crypto($this->smtp, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT, true);
        if (!$result) {
            throw new Exception("STARTTLS encryption failed");
        }
    }

    private function auth() {
        $this->write("AUTH LOGIN");
        $this->readResponse();
        $this->write(base64_encode($this->smtp_user));
        $this->readResponse();
        $this->write(base64_encode($this->smtp_pass));
        $this->readResponse();
    }

    private function mailFrom($email) {
        $this->write("MAIL FROM:<{$email}>");
        $this->readResponse();
    }

    private function rcptTo($email) {
        $this->write("RCPT TO:<{$email}>");
        $this->readResponse();
    }

    private function data() {
        $this->write("DATA");
        $this->readResponse();
    }

    private function quit() {
        $this->write("QUIT");
        $this->readResponse();
    }

    private function disconnect() {
        if ($this->smtp) {
            @fclose($this->smtp);
            $this->smtp = null;
        }
    }

    private function write($data) {
        if (!fwrite($this->smtp, $data . "\r\n")) {
            throw new Exception("Failed to write to SMTP");
        }
    }

    private function readResponse() {
        $response = '';
        while (true) {
            $line = fgets($this->smtp, 4096);
            if ($line === false) {
                throw new Exception("Failed to read SMTP response");
            }
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if ($code >= 400) {
            throw new Exception("SMTP error ($code): " . trim($response));
        }
        return $response;
    }
}
?>
