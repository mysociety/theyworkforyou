<?php

use MySociety\TheyWorkForYou\Hansard;
use MySociety\TheyWorkForYou\Memcache;
use MySociety\TheyWorkForYou\RecentAppearances;
use MySociety\TheyWorkForYou\Search\ParseArgs;

class RecentAppearancesTest extends PHPUnit\Framework\TestCase {
    public function testMemberOfBothParliaments(): void {
        $cache = new class extends Memcache {
            private array $values = [];

            public function __construct() {}

            public function get($key) {
                return $this->values[$key] ?? false;
            }

            public function set($key, $value, $timeout = 3600) {
                $this->values[$key] = $value;
            }
        };
        $hansard = $this->createMock(Hansard::class);
        $hansard->expects($this->exactly(3))->method('search')
            ->willReturnCallback(function ($query, $args) {
                $this->assertSame($query, $args['s']);
                return ['rows' => [$query]];
            });

        $appearances = new RecentAppearances($hansard, $cache);
        foreach (['mp' => 'wrans', 'msp' => 'spwrans'] as $page => $section) {
            $result = $appearances->forPerson(123, $page);
            $this->assertSame(['-section:wrans -section:spwrans speaker:123'], $result['speeches']);
            $this->assertSame(["section:$section speaker:123"], $result['written_questions']);
            $this->assertSame($result['speeches'][0], $this->linkQuery($result['more_speeches_href']));
            $this->assertSame($result['written_questions'][0], $this->linkQuery($result['more_questions_href']));
            $this->assertSame($result, $appearances->forPerson(123, $page));
        }
    }

    private function linkQuery(string $href): string {
        $original = $_GET;
        try {
            parse_str(parse_url(html_entity_decode($href), PHP_URL_QUERY), $_GET);
            return (new ParseArgs())->construct_search_string();
        } finally {
            $_GET = $original;
        }
    }
}
