<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use yesFramework\Core\Classes\Base;

/**
 * Only header building and validation are tested: nothing here calls mail().
 */
class BaseMailTest extends TestCase
{
    public function testBuildsHeadersForValidSender(): void
    {
        $headers = Base::buildMailHeaders('My Site', 'info@example.com');

        $this->assertSame(
            "Content-type: text/html; charset=UTF-8\r\nFrom: \"My Site\" <info@example.com>",
            $headers
        );
    }

    public function testAddsReplyTo(): void
    {
        $headers = Base::buildMailHeaders('My Site', 'info@example.com', 'visitor@example.org');

        $this->assertStringEndsWith("\r\nReply-To: visitor@example.org", $headers);
    }

    public function testQuotesDisplayName(): void
    {
        $headers = Base::buildMailHeaders('Evil "Name" <x@y.z>', 'info@example.com');

        $this->assertStringContainsString('From: "Evil \"Name\" <x@y.z>" <info@example.com>', $headers);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function unsafeHeaderInput(): array
    {
        return [
            'CRLF in sender' => ['Site', "a@example.com\r\nBcc: victim@example.com", ''],
            'LF in sender' => ['Site', "a@example.com\nBcc: victim@example.com", ''],
            'not an address' => ['Site', 'not-an-email', ''],
            'CRLF in name' => ["Site\r\nBcc: victim@example.com", 'a@example.com', ''],
            'CRLF in reply-to' => ['Site', 'a@example.com', "b@example.com\r\nBcc: victim@example.com"],
            'invalid reply-to' => ['Site', 'a@example.com', 'nope'],
        ];
    }

    #[DataProvider('unsafeHeaderInput')]
    public function testRejectsHeaderInjection(string $name, string $from, string $replyTo): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Base::buildMailHeaders($name, $from, $replyTo);
    }

    public function testSendMailRejectsInvalidRecipientBeforeSending(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Base::send_mail('info@example.com', "to@example.com\r\nBcc: victim@example.com", 'Subject', 'Body');
    }

    public function testSendMailRejectsLineBreakInSubject(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Base::send_mail('info@example.com', 'to@example.com', "Subject\r\nBcc: victim@example.com", 'Body');
    }
}
