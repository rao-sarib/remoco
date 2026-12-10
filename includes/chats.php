<?php
/**
 * Chat membership.
 *
 * Membership is defined by the chats row itself: the Project Manager, the
 * Team Lead, or one of the three assigned Team Members. Keeping the lookup
 * separate from the refusal means it can be tested against a database without
 * the test having to survive an exit().
 */

/**
 * The chat row if this employee is a participant of it, otherwise null.
 *
 * The employee id comes from the session or the token, never from the
 * request, so a caller cannot ask about someone else's membership.
 */
function chat_participant_row(PDO $pdo, int $chat_id, int $employee_id): ?array
{
    $stmt = $pdo->prepare(
        "SELECT * FROM chats
         WHERE chat_id = ? AND ? IN (pm_id, tl_id, tm1_id, tm2_id, tm3_id)"
    );
    // Bound as integers rather than passed to execute(), which sends every
    // value as a string. MySQL coerces and matches anyway; a stricter engine
    // compares '10' against 10 and finds nothing, so an employee would be
    // refused their own chat.
    $stmt->bindValue(1, $chat_id, PDO::PARAM_INT);
    $stmt->bindValue(2, $employee_id, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}
