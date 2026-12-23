<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 1) . "/vendor/autoload.php";
require_once "src/stats.php";
require_once "src/cache.php";
require_once "src/generator.php";

final class GeneratorTest extends TestCase
{
    public function testDefaultOptions(): void
    {
        $this->assertSame(
            ["starting_year" => null, "mode" => "daily", "exclude_days" => []],
            normalizeStatsOptions([]),
        );
    }

    public function testStartingYearIsClamped(): void
    {
        $lastYear = intval(date("Y")) - 1;
        $this->assertSame($lastYear, normalizeStatsOptions(["starting_year" => "3000"])["starting_year"]);
        $this->assertSame(2005, normalizeStatsOptions(["starting_year" => "1"])["starting_year"]);
        $this->assertSame(2019, normalizeStatsOptions(["starting_year" => "2019"])["starting_year"]);
        $this->assertNull(normalizeStatsOptions(["starting_year" => "abc"])["starting_year"]);
    }

    public function testEquivalentOptionsShareACacheKey(): void
    {
        $expected = getCacheKey("user", normalizeStatsOptions(["exclude_days" => "Sun,Sat"]));
        foreach (["Sat,Sun", "sunday, SAT", "Sun,Sat,Sun,junk"] as $excludeDays) {
            $options = normalizeStatsOptions(["exclude_days" => $excludeDays, "mode" => "junk"]);
            $this->assertSame($expected, getCacheKey("user", $options));
        }
    }

    public function testWeeklyModeIgnoresExcludedDays(): void
    {
        $this->assertSame(
            normalizeStatsOptions(["mode" => "weekly"]),
            normalizeStatsOptions(["mode" => "weekly", "exclude_days" => "Sun"]),
        );
    }
}
