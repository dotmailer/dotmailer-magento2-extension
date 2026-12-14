<?php

namespace Dotdigitalgroup\Email\Test\Integration\Adminhtml\Developer;

/**
 * @magentoAppArea adminhtml
 */
class EmailTemplatesSyncTest extends \Magento\TestFramework\TestCase\AbstractBackendController
{
    public function setUp() :void
    {
        parent::setUp();
        $this->uri = 'backend/dotdigitalgroup_email/run/sync';
        $this->resource = 'Dotdigitalgroup_Email::config';
        $this->httpMethod = \Magento\TestFramework\Request::METHOD_GET;
        $this->getRequest()->setMethod($this->httpMethod);
        $this->getRequest()->setParams(['sync-type' => 'template']);
    }

    /**
     * Test the redirection when sync email templates.
     */
    public function testEmailTemplatesSync()
    {
        $this->dispatch($this->uri);

        $this->assertTrue($this->getResponse()->isRedirect(), 'Redirect back was expected.');
        $this->assertEquals(302, $this->getResponse()->getHttpResponseCode());
    }
}
