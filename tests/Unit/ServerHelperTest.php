<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use WHMCS\Module\Server\PanelAlpha\Helper;

class ServerHelperTest extends TestCase
{
    private array $sampleServers = [
        ['id' => 5, 'name' => 'cp4.lax1.test.local'],
        ['id' => 11, 'name' => 'cp11.ams1.test.local'],
        ['id' => 15, 'name' => 'cp15.waw1.test.local'],
    ];

    public function testGenerateSecurePassword()
    {
        $length = 16;
        $string = Helper::generateSecurePassword($length);
        $this->assertEquals($length, strlen($string));
        $this->assertMatchesRegularExpression('/[a-z]/', $string);
        $this->assertMatchesRegularExpression('/[A-Z]/', $string);
        $this->assertMatchesRegularExpression('/[0-9]/', $string);
        $this->assertMatchesRegularExpression('/[!@#$%^&*()\\-_=+\\[\\]{};:,.<>?]/', $string);
    }

    public function testParseServerLocationValue()
    {
        $this->assertSame(11, Helper::parseServerLocationValue('11'));
        $this->assertSame(11, Helper::parseServerLocationValue('11|cp11.ams1.test.local'));
        $this->assertSame(11, Helper::parseServerLocationValue('11|Amsterdam, NL'));
        $this->assertNull(Helper::parseServerLocationValue('ams|Amsterdam'));
        $this->assertNull(Helper::parseServerLocationValue('Amsterdam, NL'));
        $this->assertNull(Helper::parseServerLocationValue('0'));
        $this->assertNull(Helper::parseServerLocationValue(''));
        $this->assertNull(Helper::parseServerLocationValue(null));
    }

    public function testGetServerLocationFromNumericValues()
    {
        $this->assertSame(11, Helper::getServerLocation([
            'configoptions' => ['server_location' => '11'],
            'customfields' => [],
        ]));

        $this->assertSame(11, Helper::getServerLocation([
            'configoptions' => ['location' => '11|cp11.ams1.test.local'],
            'customfields' => [],
        ]));

        $this->assertSame(11, Helper::getServerLocation([
            'configoptions' => [],
            'customfields' => ['Location' => '11|Amsterdam, NL'],
        ]));
    }

    public function testGetServerLocationPrefersServerLocationOverLocation()
    {
        $this->assertSame(5, Helper::getServerLocation([
            'configoptions' => [
                'server_location' => '5',
                'location' => '11|Amsterdam, NL',
            ],
            'customfields' => [],
        ]));
    }

    public function testGetServerLocationReturnsNullForGeoCodes()
    {
        $this->assertNull(Helper::getServerLocation([
            'configoptions' => ['location' => 'ams|Amsterdam, NL'],
            'customfields' => [],
        ]));
    }

    public function testGetServerLocationResolvesCityLabelWithServers()
    {
        $this->assertSame(11, Helper::getServerLocation([
            'configoptions' => ['server_location' => 'Amsterdam, NL'],
            'customfields' => [],
        ], $this->sampleServers));

        $this->assertSame(15, Helper::getServerLocation([
            'configoptions' => ['location' => 'Warsaw, Poland'],
            'customfields' => [],
        ], $this->sampleServers));

        $this->assertSame(5, Helper::getServerLocation([
            'configoptions' => ['server_location' => 'Los Angeles, USA'],
            'customfields' => [],
        ], $this->sampleServers));
    }

    public function testResolveServerLocationFromLabelMatchesHostname()
    {
        $this->assertSame(11, Helper::resolveServerLocationFromLabel('cp11.ams1.test.local', $this->sampleServers));
        $this->assertSame(11, Helper::resolveServerLocationFromLabel('11|cp11.ams1.test.local', $this->sampleServers));
    }

    public function testGetHostingAccountConfigExcludesLocationFields()
    {
        $config = Helper::getHostingAccountConfig([
            'configoption11' => false,
            'customfields' => [
                'location' => 'Amsterdam, NL',
                'server_location' => '11',
            ],
            'configoptions' => [
                'sites' => '3',
                'whm_package' => 'premium|Premium',
            ],
        ]);

        $this->assertArrayNotHasKey('location', $config);
        $this->assertArrayNotHasKey('Location', $config);
        $this->assertArrayNotHasKey('server_location', $config);
        $this->assertArrayNotHasKey('sites', $config);
        $this->assertSame('premium', $config['whm_package']);
    }

    public function testGetHostingAccountConfigMapsGeoAffinityForWpCloudCodes()
    {
        $config = Helper::getHostingAccountConfig([
            'configoption11' => false,
            'customfields' => [
                'location' => 'ams|Amsterdam, NL',
            ],
            'configoptions' => [],
        ]);

        $this->assertArrayNotHasKey('location', $config);
        $this->assertSame('ams', $config['geo_affinity']);
    }

    /**
     * @dataProvider geoAffinityOptionsProvider
     */
    public function testGeoAffinityOptions(array $serverConfig, array $expected)
    {
        $this->assertSame($expected, Helper::geoAffinityOptions($serverConfig));
    }

    public static function geoAffinityOptionsProvider(): array
    {
        $ams = ['text' => 'Amsterdam NL', 'value' => 'ams'];
        $bur = ['text' => 'Los Angeles, CA, USA', 'value' => 'bur'];
        $both = ['ams|Amsterdam NL', 'bur|Los Angeles CA USA'];

        return [
            'engine shape' => [['geo_affinity' => ['enabled' => true, 'data' => [$ams, $bur]]], $both],
            'flat list' => [['geo_affinity' => [$ams, $bur]], $both],
            'disabled' => [['geo_affinity' => ['enabled' => false, 'data' => [$ams]]], []],
            'empty data' => [['geo_affinity' => ['enabled' => true, 'data' => []]], []],
            'null data' => [['geo_affinity' => ['enabled' => true, 'data' => null]], []],
            'key missing' => [['whm_package' => [['text' => 'Premium', 'value' => 'premium']]], []],
            'engine empty array' => [['geo_affinity' => []], []],
            'not an array' => [['geo_affinity' => 'ams'], []],
            'item without value' => [['geo_affinity' => [['text' => 'X'], $ams]], ['ams|Amsterdam NL']],
            'item without text' => [['geo_affinity' => [['value' => 'bur'], $ams]], ['ams|Amsterdam NL']],
            'empty text' => [['geo_affinity' => [['text' => '  ', 'value' => 'bur'], $ams]], ['ams|Amsterdam NL']],
            'text only commas' => [['geo_affinity' => [['text' => ' , ', 'value' => 'bur'], $ams]], ['ams|Amsterdam NL']],
            'non array item' => [['geo_affinity' => ['ams', null, 5, $ams]], ['ams|Amsterdam NL']],
            'long value' => [['geo_affinity' => [['text' => 'Amst', 'value' => 'amst'], $ams]], ['ams|Amsterdam NL']],
            'value with comma' => [['geo_affinity' => [['text' => 'AB', 'value' => 'a,b'], $ams]], ['ams|Amsterdam NL']],
            'non string value' => [['geo_affinity' => [['text' => 'AB', 'value' => 123], $ams]], ['ams|Amsterdam NL']],
            'commas removed from text' => [
                ['geo_affinity' => [$bur]],
                ['bur|Los Angeles CA USA'],
            ],
        ];
    }

    /**
     * @dataProvider hasRealDropdownOptionProvider
     */
    public function testHasRealDropdownOption(string $options, bool $expected)
    {
        $this->assertSame($expected, Helper::hasRealDropdownOption($options));
    }

    public static function hasRealDropdownOptionProvider(): array
    {
        return [
            'empty' => ['', false],
            'single pipe' => ['|', false],
            'pipes and comma' => ['|,|', false],
            'with spaces' => [' | , |', false],
            'value and text' => ['ams|Amsterdam NL', true],
            'empty entry then real' => ['|,ams|Amsterdam NL', true],
            'plain text' => ['Amsterdam', true],
        ];
    }
}
