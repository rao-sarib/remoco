<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Chat membership.
 *
 * This is the check standing between an employee and other people's
 * conversations, their shared files and their video calls, so it is worth
 * testing against a real database rather than a stub. SQLite stands in for
 * MySQL: the query is one SELECT with an IN over five columns, which both
 * engines treat the same way.
 */
final class ChatParticipantTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $this->pdo->exec(
            'CREATE TABLE chats (
                chat_id INTEGER PRIMARY KEY,
                chat_title TEXT,
                task_id INTEGER,
                pm_id INTEGER, tl_id INTEGER,
                tm1_id INTEGER, tm2_id INTEGER, tm3_id INTEGER
            )'
        );
        // One chat: PM 10, TL 20, members 31/32, third slot empty.
        $this->pdo->exec(
            "INSERT INTO chats (chat_id, chat_title, task_id, pm_id, tl_id, tm1_id, tm2_id, tm3_id)
             VALUES (1, 'Website rebuild', 100, 10, 20, 31, 32, NULL)"
        );
        // A second chat nobody from the first belongs to.
        $this->pdo->exec(
            "INSERT INTO chats (chat_id, chat_title, task_id, pm_id, tl_id, tm1_id, tm2_id, tm3_id)
             VALUES (2, 'Other team', 200, 50, 60, 71, NULL, NULL)"
        );
    }

    /** @dataProvider participants */
    public function testParticipantGetsTheRow(int $employee_id, string $role): void
    {
        $row = chat_participant_row($this->pdo, 1, $employee_id);

        self::assertIsArray($row, $role . ' should be a participant');
        self::assertSame(1, (int) $row['chat_id']);
    }

    public static function participants(): array
    {
        return [
            'project manager' => [10, 'the PM'],
            'team lead'       => [20, 'the TL'],
            'first member'    => [31, 'tm1'],
            'second member'   => [32, 'tm2'],
        ];
    }

    public function testNonParticipantGetsNothing(): void
    {
        self::assertNull(chat_participant_row($this->pdo, 1, 99));
    }

    public function testMemberOfAnotherChatCannotReachThisOne(): void
    {
        // Employee 50 is the PM of chat 2 and a stranger to chat 1.
        self::assertNull(chat_participant_row($this->pdo, 1, 50));
        self::assertIsArray(chat_participant_row($this->pdo, 2, 50));
    }

    public function testMissingChatGetsNothing(): void
    {
        // Answers the same as "not yours", so a caller cannot tell a chat
        // that exists from one that does not.
        self::assertNull(chat_participant_row($this->pdo, 404, 10));
    }

    public function testEmptyMemberSlotIsNotMatchedByZero(): void
    {
        // tm3_id is NULL on chat 1. An employee id of 0 must not match it,
        // which is what a lax comparison against an unset slot would do.
        self::assertNull(chat_participant_row($this->pdo, 1, 0));
    }
}
