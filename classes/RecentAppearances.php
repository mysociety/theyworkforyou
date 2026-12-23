<?php

namespace MySociety\TheyWorkForYou;

class RecentAppearances {
    public function __construct(
        private Hansard $hansard,
        private Memcache $cache,
    ) {}

    public function forPerson(int $personId, string $page): array {
        // A person may have served in both parliaments.
        $speeches = '-section:wrans -section:spwrans';
        $questions = $page === 'msp' ? 'section:spwrans' : 'section:wrans';

        $url = new Url('search');
        $url->insert(['pid' => $personId, 'pop' => 1]);

        return [
            'speeches' => $this->rows("$speeches speaker:$personId"),
            'written_questions' => $this->rows("$questions speaker:$personId"),
            'more_href' => $url->generate(),
            'more_speeches_href' => $url->generate('html', ['s' => $speeches]),
            'more_questions_href' => $url->generate('html', ['s' => $questions]),
        ];
    }

    private function rows(string $query): array {
        $key = 'recent_appearances:' . LANGUAGE . ':' . rawurlencode($query);
        $cached = $this->cache->get($key);
        if ($cached !== false) {
            return unserialize($cached);
        }

        $results = $this->hansard->search($query, [
            's' => $query,
            'p' => 1,
            'num' => 8,
            'pop' => 1,
            'o' => 'd',
        ]);
        $rows = $results['rows'] ?? [];
        $this->cache->set($key, serialize($rows), 3600);
        return $rows;
    }
}
