<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The access check that replaced fourteen hand-written guards.
 *
 * Those guards disagreed with each other: most tested user_type, designation
 * and employee_id, but pm_home.php tested only employee_id, and tl_assign.php
 * and tl_home.php never tested user_type at all. These tests pin the single
 * rule they were all replaced by, including the cases the loose copies let
 * through.
 */
final class RequireRoleTest extends TestCase
{
    private const TEAM_LEAD = [
        'user_type'   => 'employee',
        'employee_id' => 7,
        'designation' => 'Team Lead',
    ];

    public function testMatchingDesignationIsAllowed(): void
    {
        self::assertTrue(session_role_allowed(self::TEAM_LEAD, ['Team Lead']));
    }

    public function testOneOfSeveralDesignationsIsAllowed(): void
    {
        self::assertTrue(
            session_role_allowed(self::TEAM_LEAD, ['Project Manager', 'Team Lead'])
        );
    }

    public function testWrongDesignationIsRefused(): void
    {
        self::assertFalse(session_role_allowed(self::TEAM_LEAD, ['Team Member']));
        self::assertFalse(session_role_allowed(self::TEAM_LEAD, ['Project Manager']));
    }

    public function testNoDesignationsMeansAnySignedInEmployee(): void
    {
        self::assertTrue(session_role_allowed(self::TEAM_LEAD));
        self::assertTrue(session_role_allowed(
            ['user_type' => 'employee', 'employee_id' => 1, 'designation' => 'Team Member']
        ));
    }

    public function testEmptySessionIsRefused(): void
    {
        self::assertFalse(session_role_allowed([]));
        self::assertFalse(session_role_allowed([], ['Team Lead']));
    }

    public function testCompanySessionIsNotAnEmployee(): void
    {
        // reports_analytics.php and set_alerts.php are company-only; the
        // employee guard must not accept a company session, or the two
        // would overlap.
        $company = ['user_type' => 'company', 'company_id' => 'ABC123'];

        self::assertFalse(session_role_allowed($company));
        self::assertTrue(session_is_company($company));
    }

    public function testEmployeeSessionIsNotACompany(): void
    {
        self::assertFalse(session_is_company(self::TEAM_LEAD));
    }

    public function testDesignationWithoutUserTypeIsRefused(): void
    {
        // The hole in tl_assign.php and tl_home.php: they checked the
        // designation but never that this was an employee session.
        self::assertFalse(session_role_allowed(
            ['designation' => 'Team Lead', 'employee_id' => 7],
            ['Team Lead']
        ));
    }

    public function testSignedInWithoutEmployeeIdIsRefused(): void
    {
        self::assertFalse(session_role_allowed(
            ['user_type' => 'employee', 'designation' => 'Team Lead'],
            ['Team Lead']
        ));
    }

    public function testDesignationComparisonIsExact(): void
    {
        // in_array with strict comparison: no type juggling, no case folding.
        self::assertFalse(session_role_allowed(self::TEAM_LEAD, ['team lead']));
        self::assertFalse(session_role_allowed(self::TEAM_LEAD, ['Team Lead ']));
        self::assertFalse(session_role_allowed(
            ['user_type' => 'employee', 'employee_id' => 1, 'designation' => 0],
            ['Team Lead']
        ));
    }
}
