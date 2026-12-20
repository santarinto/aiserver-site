<?php

namespace App\Tests\Classification;

use App\Classification\ClientClassifier;
use App\Classification\TrafficClass;
use PHPUnit\Framework\TestCase;

final class ClientClassifierTest extends TestCase
{
    private ClientClassifier $classifier;

    protected function setUp(): void
    {
        $this->classifier = new ClientClassifier([
            'ignore' => [
                'bench',
                '*-bench',
                '*probe*',
                '*smoke*',
                '*check*',
                '*verify*',
                '*acceptance*',
                '*-test',
                'test-*',
                'stress-*',
                'technical-*',
            ],
            'chat' => ['web-chat'],
            'chat_sources' => ['chat_history'],
        ]);
    }

    public function testNullAndEmptyClientsAreIgnored(): void
    {
        self::assertSame(TrafficClass::Ignore, $this->classifier->classify(null, 'chat_history'));
        self::assertSame(TrafficClass::Ignore, $this->classifier->classify('', 'stats_requests'));
        self::assertSame(TrafficClass::Ignore, $this->classifier->classify('   ', 'stats_requests'));
    }

    public function testIgnorePatternsMatchCaseInsensitively(): void
    {
        foreach ([
            'bench',
            'team-bench',
            'smoke-check',
            'my-probe',
            'nightly-check',
            'verify-run',
            'acceptance-suite',
            'nightly-test',
            'test-client',
            'stress-load',
            'Technical-Curl',
        ] as $client) {
            self::assertSame(
                TrafficClass::Ignore,
                $this->classifier->classify($client, 'stats_requests'),
                $client,
            );
        }
    }

    public function testIgnoreWinsOverChatSourceAndExplicitChat(): void
    {
        self::assertSame(TrafficClass::Ignore, $this->classifier->classify('smoke-probe', 'chat_history'));
        self::assertSame(TrafficClass::Ignore, $this->classifier->classify('team-bench', 'chat_history'));
    }

    public function testExplicitChatClientCountsAsChatFromAnySource(): void
    {
        self::assertSame(TrafficClass::Chat, $this->classifier->classify('web-chat', 'stats_requests'));
        self::assertSame(TrafficClass::Chat, $this->classifier->classify('Web-Chat', 'stats_requests'));
    }

    public function testNonIgnoredChatHistoryClientCountsAsChat(): void
    {
        self::assertSame(TrafficClass::Chat, $this->classifier->classify('some-chat-client', 'chat_history'));
    }

    public function testOtherRealClientsCountAsAgent(): void
    {
        self::assertSame(TrafficClass::Agent, $this->classifier->classify('agent-cli', 'stats_requests'));
        self::assertSame(TrafficClass::Agent, $this->classifier->classify('opencode/latest/cli', 'stats_requests'));
        self::assertSame(TrafficClass::Agent, $this->classifier->classify('other-client', 'stats_requests'));
    }

    public function testLoadsRulesFromExampleFile(): void
    {
        $classifier = new ClientClassifier(dirname(__DIR__, 2).'/config/client_rules.example.php');

        self::assertSame(TrafficClass::Ignore, $classifier->classify('example-bench', 'stats_requests'));
        self::assertSame(TrafficClass::Chat, $classifier->classify('example-web-chat', 'stats_requests'));
        self::assertSame(TrafficClass::Agent, $classifier->classify('agent-cli', 'stats_requests'));

        $relative = new ClientClassifier('config/client_rules.example.php');
        self::assertSame(TrafficClass::Chat, $relative->classify('example-web-chat', 'stats_requests'));
    }
}
