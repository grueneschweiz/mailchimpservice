<?php /** @noinspection PhpUnhandledExceptionInspection */

namespace App\Http;

use Tests\TestCase;

class MailChimpClientTest extends TestCase
{
    private MailChimpClient $client;

    public function setUp(): void
    {
        parent::setUp();

        // no requests are made, the key must only have a valid format
        $this->client = new MailChimpClient('apikey-us1', 'listid');
    }

    private function toArray(array $updates): array
    {
        $result = [];
        foreach ($updates as $update) {
            $result[$update->name] = $update->status;
        }

        return $result;
    }

    public function testCalculateTagUpdates__unmanaged_removesAllOthers(): void
    {
        $updates = $this->client->calculateTagUpdates(
            ['member', 'manual-test', 'energy'],
            ['member', 'climate']
        );

        $this->assertEquals([
            'manual-test' => 'inactive',
            'energy' => 'inactive',
            'climate' => 'active',
        ], $this->toArray($updates));
    }

    public function testCalculateTagUpdates__managed_removesOnlyManaged(): void
    {
        $this->client->setManagedTags(['member', 'energy', 'climate']);

        $updates = $this->client->calculateTagUpdates(
            ['member', 'manual-test', 'energy'],
            ['member', 'climate']
        );

        $this->assertEquals([
            'energy' => 'inactive',
            'climate' => 'active',
        ], $this->toArray($updates));
    }

    public function testCalculateTagUpdates__managed_addsUnmanaged(): void
    {
        $this->client->setManagedTags(['member']);

        $updates = $this->client->calculateTagUpdates([], ['climate']);

        $this->assertEquals(['climate' => 'active'], $this->toArray($updates));
    }

    public function testCalculateTagUpdates__managed_caseInsensitiveAndTrimmed(): void
    {
        $this->client->setManagedTags([' MEMBER ', 'Française']);

        $updates = $this->client->calculateTagUpdates(
            ['Member', 'FRANÇAISE', 'manual-test'],
            []
        );

        $this->assertEquals([
            'Member' => 'inactive',
            'FRANÇAISE' => 'inactive',
        ], $this->toArray($updates));
    }

    public function testCalculateTagUpdates__unmanaged_currentVsNewCaseInsensitive(): void
    {
        $updates = $this->client->calculateTagUpdates(['deutsch', ' member'], ['Deutsch', 'MEMBER']);

        $this->assertEquals([], $this->toArray($updates));
    }

    public function testCalculateTagUpdates__managed_currentVsNewCaseInsensitive(): void
    {
        $this->client->setManagedTags(['Deutsch', 'member']);

        $updates = $this->client->calculateTagUpdates(['deutsch', 'member'], ['Deutsch']);

        $this->assertEquals(['member' => 'inactive'], $this->toArray($updates));
    }

    public function testCalculateTagUpdates__newTagsAsArrays(): void
    {
        $this->client->setManagedTags(['energy']);

        $updates = $this->client->calculateTagUpdates(
            ['climate', 'energy', 'manual-test'],
            [['name' => 'climate'], ['name' => 'agriculture']]
        );

        $this->assertEquals([
            'energy' => 'inactive',
            'agriculture' => 'active',
        ], $this->toArray($updates));
    }

    public function testCalculateTagUpdates__resetManagedTags(): void
    {
        $this->client->setManagedTags(['energy']);
        $this->client->setManagedTags(null);

        $updates = $this->client->calculateTagUpdates(['manual-test'], []);

        $this->assertEquals(['manual-test' => 'inactive'], $this->toArray($updates));
    }
}
