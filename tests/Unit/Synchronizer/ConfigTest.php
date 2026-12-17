<?php /** @noinspection PhpUnhandledExceptionInspection */

namespace App\Synchronizer;


use App\Exceptions\ConfigException;
use App\Synchronizer\Mapper\FieldMapFacade;
use Tests\TestCase;

class ConfigTest extends TestCase
{
    /**
     * @var Config
     */
    private $config;
    
    public function setUp(): void
    {
        parent::setUp();
        
        config(['app.config_base_path' => 'tests']);
        
        $this->config = new Config('test.io.yml');
    }
    
    public function testGetCrmCredentials()
    {
        $cred = $this->config->getCrmCredentials();
        
        $this->assertEquals(1, $cred['clientId']);
        $this->assertEquals('crmclientsecret', $cred['clientSecret']);
        $this->assertEquals('https://crmclient.url', $cred['url']);
    }
    
    public function testGetMailchimpCredentials()
    {
        $cred = $this->config->getMailchimpCredentials();
        
        $this->assertEquals('apikey', $cred['apikey']);
    }
    
    public function testGetDataOwner()
    {
        $owner = $this->config->getDataOwner();
        
        $this->assertEquals('dataowner@example.com', $owner['email']);
        $this->assertEquals('dataowner', $owner['name']);
    }
    
    public function testFieldMaps()
    {
        $maps = $this->config->getFieldMaps();
        
        foreach ($maps as $map) {
            $this->assertInstanceOf(FieldMapFacade::class, $map);
        }
    }
    
    public function testGetCrmEmailKey()
    {
        $this->assertEquals('email1', $this->config->getCrmEmailKey());
    }
    
    public function testSyncAll()
    {
        $this->assertFalse($this->config->getSyncAll());
    }
    
    public function testGetMailchimpListId()
    {
        $this->assertEquals('6f33e28fa3', $this->config->getMailchimpListId());
    }
    
    public function testGetMailchimpKeyOfCrmId()
    {
        $this->assertEquals('WEBLINGID', $this->config->getMailchimpKeyOfCrmId());
    }
    
    public function testIsValid()
    {
        $this->assertTrue($this->config->isValid());
    }
    
    public function testIsValid__false()
    {
        $config = new Config('test_invalid.io.yml');
        $this->assertFalse($config->isValid());
    }
    
    public function testGetErrors()
    {
        $config = new Config('test_invalid.io.yml');
        $this->assertCount(5, $config->getErrors());
    }
    
    public function testGetPrioritizedGroups(): void
    {
        $this->assertEqualsCanonicalizing([1234567, 7654321], $this->config->getPrioritizedGroups());
    }

    public function testGetRequiredMergeFieldsForSync_DefaultEmpty(): void
    {
        $this->assertEquals([], $this->config->getRequiredMergeFieldsForSync());
    }

    public function testGetRequiredMergeFieldsForSync_WhenConfigured(): void
    {
        $reflection = new \ReflectionObject($this->config);
        $prop = $reflection->getProperty('mailchimpToCrm');
        $prop->setAccessible(true);
        $mailchimpToCrm = $prop->getValue($this->config);
        $mailchimpToCrm['requiredMergeFieldsForSync'] = ['FNAME', 'LNAME'];
        $prop->setValue($this->config, $mailchimpToCrm);

        $this->assertEquals(['FNAME', 'LNAME'], $this->config->getRequiredMergeFieldsForSync());
    }

    private function setPreserveUnmanagedTags(Config $config, $value): void
    {
        $reflection = new \ReflectionObject($config);
        $prop = $reflection->getProperty('mailchimp');
        $prop->setAccessible(true);
        $mailchimp = $prop->getValue($config);
        $mailchimp['preserveUnmanagedTags'] = $value;
        $prop->setValue($config, $mailchimp);
    }

    public function testPreserveUnmanagedTags_missing(): void
    {
        $this->assertFalse($this->config->isPreserveUnmanagedTagsEnabled());
        $this->assertNull($this->config->getManagedTagsIfEnabled());
        $this->assertEquals([], $this->config->getUnmanagedConfiguredTags());
    }

    public function testPreserveUnmanagedTags_disabled_noValidation(): void
    {
        $this->setPreserveUnmanagedTags($this->config, ['enabled' => false, 'managedTags' => []]);

        $this->assertFalse($this->config->isPreserveUnmanagedTagsEnabled());
        $this->assertNull($this->config->getManagedTagsIfEnabled());
        $this->assertTrue($this->config->isValid());
    }

    public function testPreserveUnmanagedTags_enabled(): void
    {
        $config = new Config('test.managed-tags.yml');

        $this->assertTrue($config->isPreserveUnmanagedTagsEnabled());
        $this->assertContains('member', $config->getManagedTags());
        $this->assertContains('BE', $config->getManagedTagsIfEnabled());
        $this->assertTrue($config->isValid());
        $this->assertEquals([], $config->getUnmanagedConfiguredTags());
    }

    public function testPreserveUnmanagedTags_enabled_missingList(): void
    {
        $this->setPreserveUnmanagedTags($this->config, ['enabled' => true]);

        $this->assertFalse($this->config->isValid());
        $this->expectException(ConfigException::class);
        $this->config->getManagedTags();
    }

    public function testPreserveUnmanagedTags_enabled_emptyList(): void
    {
        $this->setPreserveUnmanagedTags($this->config, ['enabled' => true, 'managedTags' => []]);

        $this->assertFalse($this->config->isValid());
        $this->expectException(ConfigException::class);
        $this->config->getManagedTags();
    }

    public function testPreserveUnmanagedTags_enabled_emptyString(): void
    {
        $this->setPreserveUnmanagedTags($this->config, ['enabled' => true, 'managedTags' => ['member', ' ']]);

        $this->assertFalse($this->config->isValid());
        $this->expectException(ConfigException::class);
        $this->config->getManagedTags();
    }

    public function testGetUnmanagedConfiguredTags(): void
    {
        $this->setPreserveUnmanagedTags($this->config, [
            'enabled' => true,
            'managedTags' => ['MEMBER', 'deutsch', 'Française', 'journalist'],
        ]);

        $this->assertEqualsCanonicalizing(
            ['Italiano', 'donor', 'New'],
            $this->config->getUnmanagedConfiguredTags()
        );
    }
}
