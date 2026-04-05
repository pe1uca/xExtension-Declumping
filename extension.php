<?php

final class DeclumpingExtension extends Minz_Extension {

    private $consecutiveFeeds = 2;

    public function init() {
        parent::init();

        $this->registerHook(Minz_HookType::FeedsListBeforeActualize, [
            $this,
            'processFeedsList',
        ]);
    }

    /**
     * @param array<int,FreshRSS_Feed> $feedsList The list of feeds FreshRSS intents to process
     * @return array<int,FreshRSS_Feed>|Traversable
     */
    public function processFeedsList(array $feedsList): Traversable {
        $feedsList = $this->alternateFeeds($feedsList);
        return $feedsList;
    }

    private function alternateFeeds(array $feedsList): Traversable {
        $feedsPerhosts = [];
        $muteFeeds = [];
        foreach ($feedsList as $feed) {
            // Ignore mute feeds.
            if ($feed->mute()) {
                // Still track them to merge them at the end (needed for some flows by FreshRSS)
                $muteFeeds[$feed->id()] = $feed;
                continue;
            }
            $host = parse_url($feed->url(), PHP_URL_HOST);
            if (!isset($feedsPerhosts[$host])) $feedsPerhosts[$host] = [];
            $feedsPerhosts[$host][] = $feed;
        }

        uasort($feedsPerhosts, function($a, $b) { return count($b) - count($a); });

        $res = [];

        $hosts = array_keys($feedsPerhosts);
        $currHostIdx = 0;
        $currHost = $hosts[$currHostIdx] ?? null;
        while(!empty($feedsPerhosts) && null !== $currHost) {
            $hostFeeds = $feedsPerhosts[$currHost] ?? null;
            $feedsActualizedCount = 0;
            while($feedsActualizedCount < $this->consecutiveFeeds && !empty($feedsPerhosts[$currHost])) {
                $feed = array_shift($feedsPerhosts[$currHost]);
                $lastUpdate = $feed->lastUpdate();

                yield $feed->id() => $feed;

                if ($feed->lastUpdate() != $lastUpdate) {
                    $feedsActualizedCount++;
                }
            }
            
            if (empty($feedsPerhosts[$currHost])) {
                unset($feedsPerhosts[$currHost], $hosts[$currHostIdx--]);
                $hosts = array_values($hosts);
            }
            ++$currHostIdx;
            if ($currHostIdx >= count($hosts)) $currHostIdx = 0;
            $currHost = $hosts[$currHostIdx] ?? null;
        }

        foreach ($muteFeeds as $feed) {
            yield $feed->id() => $feed;
        }
    }
}