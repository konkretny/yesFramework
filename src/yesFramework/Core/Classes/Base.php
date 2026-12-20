<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

interface BaseInterface
{
        public static function load_view(string $template, string $content, array $var = []): void;
        public static function send_service_email(string $toemail, string $title, string $message_body): void;
        public static function send_mail(string $fromemail, string $toemail, string $title, string $message_body, string $replyto = ''): void;
}



/**
 * The base class
 */
class Base implements BaseInterface
{

        /**
         * Function load view
         * @param string $template
         * @param string $content
         * @param mixed[] $var
         */
        public static function load_view(string $template, string $content, array $var = []): void
        {
                self::assertViewName($template);
                self::assertViewName($content);

                extract($var, EXTR_SKIP);
                $view = new View();
                ob_start();
                require __DIR__ . '/../../App/Views/' . $content;
                $body_content = ob_get_clean();
                require __DIR__ . '/../../App/Views/' . $template;
        }

        /**
         * Send an HTML e-mail from the site's main address (MAIN_EMAIL)
         * @param string $toemail
         * @param string $title
         * @param string $message_body HTML — escape user data with e() before putting it here
         *
         * @throws \InvalidArgumentException When an address or the subject is not safe to use
         */
        public static function send_service_email(string $toemail, string $title, string $message_body): void
        {
                self::send_mail(MAIN_EMAIL, $toemail, $title, $message_body);
        }

        /**
         * Send an HTML e-mail
         *
         * For contact forms keep $fromemail as your own address and pass the visitor's address
         * as $replyto: mail "From" a foreign domain is usually rejected as spam (SPF/DMARC).
         *
         * @param string $fromemail
         * @param string $toemail
         * @param string $title
         * @param string $message_body HTML — escape user data with e() before putting it here
         * @param string $replyto Optional Reply-To address
         *
         * @throws \InvalidArgumentException When an address or the subject is not safe to use
         */
        public static function send_mail(string $fromemail, string $toemail, string $title, string $message_body, string $replyto = ''): void
        {
                $toemail = trim($toemail);
                self::assertEmail($toemail, 'recipient');
                self::assertHeaderSafe($title, 'subject');

                mail($toemail, $title, $message_body, self::buildMailHeaders(NAME, $fromemail, $replyto));
        }

        /**
         * Build mail headers, rejecting anything that could inject extra headers (CR/LF)
         *
         * @throws \InvalidArgumentException
         */
        public static function buildMailHeaders(string $fromname, string $fromemail, string $replyto = ''): string
        {
                $fromemail = trim($fromemail);
                self::assertEmail($fromemail, 'sender');
                self::assertHeaderSafe($fromname, 'sender name');

                // Quoted display name, so characters like < > , " cannot change the address
                $headers = [
                        'Content-type: text/html; charset=UTF-8',
                        'From: "' . addcslashes($fromname, '"\\') . '" <' . $fromemail . '>',
                ];

                $replyto = trim($replyto);
                if ($replyto !== '') {
                        self::assertEmail($replyto, 'reply-to');
                        $headers[] = 'Reply-To: ' . $replyto;
                }

                return implode("\r\n", $headers);
        }

        /**
         * View names: letters, digits, "_", "-", optional subfolders, ending in .php — never "../"
         *
         * @throws \InvalidArgumentException
         */
        private static function assertViewName(string $name): void
        {
                if (preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*\.php$#', $name) !== 1) {
                        throw new \InvalidArgumentException('Invalid view name');
                }
        }

        private static function assertEmail(string $email, string $label): void
        {
                if (!Validator::isEmail($email) || preg_match('/[\r\n\0]/', $email) === 1) {
                        throw new \InvalidArgumentException("Invalid {$label} e-mail address");
                }
        }

        private static function assertHeaderSafe(string $value, string $label): void
        {
                if (preg_match('/[\r\n\0]/', $value) === 1) {
                        throw new \InvalidArgumentException("Line breaks are not allowed in the {$label}");
                }
        }
}
