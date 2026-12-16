<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use WHMCS\Module\Server\PanelAlpha\Helper;

/**
 * The Location rule: a plan offers its group's servers as Location for every rule
 * except specific_server, and only when the group has servers. Rule names are not
 * listed in the code, so a new rule such as least_load cannot bring back the
 * "1|Location 1" sample values.
 */
class PlanLocationHelperTest extends TestCase
{
    private const GROUP_SERVERS = [
        ['id' => 7, 'name' => 'Node A'],
        ['id' => 8, 'name' => 'Node B'],
    ];

    private static function plan(?string $rule, $group): array
    {
        return [
            'id' => 3,
            'server_assign_rule' => $rule,
            'hosting_server_group' => $group,
            // getFormattedPlans falls back to account_config when there are no account_config_fields.
            'account_config' => ['space_quota' => 1024],
        ];
    }

    private static function group(array $servers): array
    {
        return [
            'id' => 2,
            'name' => 'Group',
            'server_type' => 'shared',
            'is_dedicated' => false,
            'servers' => $servers,
        ];
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
     */
    public function locationPlansProvider(): array
    {
        $group = self::group(self::GROUP_SERVERS);
        $expected = ['7|Node A', '8|Node B'];

        return [
            'random with group' => [self::plan('random', $group), $expected],
            'least_accounts with group' => [self::plan('least_accounts', $group), $expected],
            'least_load with group' => [self::plan('least_load', $group), $expected],
            'null rule with group' => [self::plan(null, $group), $expected],
            'specific_server with group' => [self::plan('specific_server', $group), []],
            'random without group' => [self::plan('random', null), []],
            'least_accounts without group' => [self::plan('least_accounts', null), []],
            'least_load without group' => [self::plan('least_load', null), []],
            'null rule without group' => [self::plan(null, null), []],
            'least_load with empty group' => [self::plan('least_load', self::group([])), []],
            'least_load with group without servers key' => [
                self::plan('least_load', ['id' => 2, 'name' => 'Group']),
                [],
            ],
            'least_load with servers not an array' => [
                self::plan('least_load', ['id' => 2, 'name' => 'Group', 'servers' => 'x']),
                [],
            ],
            'server with id 0 is skipped' => [
                self::plan('least_load', self::group([['id' => 0, 'name' => 'Zero'], ['id' => 8, 'name' => 'Node B']])),
                ['8|Node B'],
            ],
            'server with non-numeric id is skipped' => [
                self::plan('least_load', self::group([['id' => 'abc', 'name' => 'Bad'], ['id' => 7, 'name' => 'Node A']])),
                ['7|Node A'],
            ],
            'server with numeric string id is kept' => [
                self::plan('least_load', self::group([['id' => '9', 'name' => 'Node C']])),
                ['9|Node C'],
            ],
        ];
    }

    /**
     * @dataProvider locationPlansProvider
     */
    public function testGetServerLocationSubOptionNames(array $plan, array $expected)
    {
        $this->assertSame($expected, Helper::getServerLocationSubOptionNames($plan));
    }

    /**
     * @dataProvider locationPlansProvider
     */
    public function testGetPlanLocationServers(array $plan, array $expected)
    {
        $expectedServers = array_map(static function (string $name) {
            [$id, $label] = explode('|', $name, 2);
            return ['id' => (int) $id, 'name' => $label];
        }, $expected);

        $this->assertSame($expectedServers, Helper::getPlanLocationServers($plan));
        $this->assertSame($expected !== [], Helper::planOffersServerLocation($plan));
    }

    /**
     * @dataProvider locationPlansProvider
     */
    public function testGetFormattedPlansOffersServerLocationByTheSameRule(array $plan, array $expected)
    {
        $formatted = Helper::getFormattedPlans([$plan])[0];

        $expectedOptions = ['space_quota', 'sites'];
        if ($expected !== []) {
            $expectedOptions[] = 'server_location';
        }

        $this->assertSame($expectedOptions, $formatted['configurable_options']);
        $this->assertSame(json_encode($expectedOptions), $formatted['configurable_options_json']);
    }

    /**
     * @return array<string, array{0: list<string>, 1: list<string>, 2: list<string>}>
     */
    public function staleSubOptionsProvider(): array
    {
        return [
            'placeholders and one current server' => [
                ['1|Location 1', '2|Location 2', '7|Node A'],
                ['7|Node A', '8|Node B'],
                ['1|Location 1', '2|Location 2'],
            ],
            'renamed server' => [
                ['5|Old'],
                ['5|New'],
                ['5|Old'],
            ],
            'no existing sub options' => [
                [],
                ['7|Node A'],
                [],
            ],
        ];
    }

    /**
     * @dataProvider staleSubOptionsProvider
     */
    public function testGetStaleSubOptionNames(array $existing, array $current, array $expected)
    {
        $this->assertSame($expected, Helper::getStaleSubOptionNames($existing, $current));
    }

    /**
     * @return array<string, array{0: int|null, 1: array<string, mixed>, 2: int|null}>
     */
    public function filterServerLocationProvider(): array
    {
        $group = self::group(self::GROUP_SERVERS);

        return [
            'id in group is kept' => [8, self::plan('least_load', $group), 8],
            'placeholder id not in group' => [1, self::plan('least_load', $group), null],
            'id of a server outside the group' => [15, self::plan('least_load', $group), null],
            'specific_server plan' => [7, self::plan('specific_server', $group), null],
            'plan without group' => [7, self::plan('least_load', null), null],
            'null input' => [null, self::plan('least_load', $group), null],
        ];
    }

    /**
     * @dataProvider filterServerLocationProvider
     */
    public function testFilterServerLocationForPlan(?int $serverId, array $plan, ?int $expected)
    {
        $this->assertSame($expected, Helper::filterServerLocationForPlan($serverId, $plan));
    }

    /**
     * Location choices come only from the plan's group, so the config must not hold
     * sample values that the generate hook could write again.
     */
    public function testServerLocationConfigHasNoSampleOptions()
    {
        $field = Helper::getConfig('configurable-options.server_location');

        $this->assertIsArray($field);
        $this->assertArrayNotHasKey('options', $field);
        $this->assertSame('server_location|Location', $field['name']);
    }
}
