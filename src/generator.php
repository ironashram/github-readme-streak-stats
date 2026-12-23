<?php

declare(strict_types=1);

/**
 * Generate streak stats for a GitHub user from request-style parameters.
 *
 * @param string $user GitHub username to get stats for
 * @param array<string,mixed> $params Options that affect fetching and streak calculation
 * @return array<string,mixed> The calculated streak stats
 */
function generateStreakStats(string $user, array $params = []): array
{
    $user = preg_replace("/[^a-zA-Z0-9\-]/", "", $user);
    if ($user === "") {
        throw new InvalidArgumentException("GitHub username is required.", 400);
    }

    $options = normalizeStatsOptions($params);

    // Check if cache is disabled
    $useCache = !isset($_SERVER["DISABLE_CACHE"]) || strtolower(strval($_SERVER["DISABLE_CACHE"])) !== "true";

    // Check for cached stats first (24 hour cache) unless cache is disabled
    $cachedStats = $useCache ? getCachedStats($user, $options) : null;

    if (!statsMissingOrStale($cachedStats)) {
        return $cachedStats;
    }

    // Fetch fresh data from GitHub API
    $contributionGraphs = getContributionGraphs($user, $options["starting_year"]);
    $contributions = getContributionDates($contributionGraphs);

    if ($options["mode"] === "weekly") {
        $stats = getWeeklyContributionStats($contributions);
    } else {
        $stats = getContributionStats($contributions, $options["exclude_days"]);
    }

    // Cache the stats for 24 hours unless cache is disabled
    if ($useCache) {
        setCachedStats($user, $options, $stats);
    }

    return $stats;
}

function normalizeStatsOptions(array $params): array
{
    $startingYear = intval($params["starting_year"] ?? 0);
    $mode = ($params["mode"] ?? "") === "weekly" ? "weekly" : "daily";
    $excludeDays = normalizeDays(explode(",", strval($params["exclude_days"] ?? "")));

    return [
        "starting_year" => $startingYear === 0 ? null : max(2005, min($startingYear, intval(date("Y")) - 1)),
        "mode" => $mode,
        "exclude_days" =>
            $mode === "weekly"
                ? []
                : array_values(array_intersect(["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"], $excludeDays)),
    ];
}

/**
 * Check if cached stats are missing or stale - Streak may be outdated if it ends before today
 *
 * @param array|null $cachedStats The cached stats to check
 * @return bool True if the cached stats are stale and should be refreshed
 */
function statsMissingOrStale(?array $cachedStats): bool
{
    // If there are no cached stats, we need to refresh
    if ($cachedStats === null) {
        return true;
    }

    // If the cached stats don't have the expected structure, consider them stale
    if (!isset($cachedStats["currentStreak"]["end"]) || !isset($cachedStats["currentStreak"]["length"])) {
        return true;
    }

    // If the current streak length is 0, we can consider it stale to allow for new streaks to be detected without waiting for the cache to expire
    $currentStreakLength = $cachedStats["currentStreak"]["length"];
    if ($currentStreakLength === 0) {
        return true;
    }

    // Check if the current streak ends before today (or before the start of the week for weekly mode)
    // If the streak ends before today, it may be outdated and we should refresh to check for new contributions
    $currentStreakEnd = $cachedStats["currentStreak"]["end"];
    $mode = $cachedStats["mode"] ?? "daily";

    if ($mode === "weekly") {
        $startOfWeek = date("Y-m-d", strtotime("last Sunday"));
        return $currentStreakEnd < $startOfWeek;
    } else {
        return $currentStreakEnd < date("Y-m-d");
    }
}
