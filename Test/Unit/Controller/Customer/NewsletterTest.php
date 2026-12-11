<?php

namespace Dotdigitalgroup\Email\Test\Unit\Controller\Customer;

use Dotdigitalgroup\Email\Controller\Customer\Newsletter;
use Dotdigitalgroup\Email\Model\Apiconnector\Client;
use Dotdigitalgroup\Email\Model\Customer\Account\Configuration;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class NewsletterTest extends TestCase
{
    #[DataProvider('dataFieldsProvider')]
    public function testOnlyConfiguredDataFieldsAreWritten(
        ?string $configured,
        array $submitted,
        array $expectedKeys
    ): void {
        $dataFields = [];
        foreach (['FIRSTNAME', 'LIFETIMEVALUE', 'LOYALTYTIER'] as $name) {
            $dataFields[] = (object) ['name' => $name, 'type' => 'String'];
        }

        $client = $this->createMock(Client::class);
        $client->method('getDataFields')->willReturn($dataFields);
        $client->expects($expectedKeys ? $this->once() : $this->never())
            ->method('updateContactDatafieldsByEmail')
            ->with(
                'a@example.com',
                array_map(fn ($key) => ['Key' => $key, 'Value' => 'x'], $expectedKeys)
            )
            ->willReturn(new \stdClass());

        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturn($submitted);

        $config = $this->createMock(Configuration::class);
        $config->method('canShowDataFields')->willReturn(true);
        $config->method('getDataFieldsToShow')->willReturn($configured);

        $controller = (new \ReflectionClass(Newsletter::class))->newInstanceWithoutConstructor();
        foreach (['request' => $request, 'accountConfig' => $config] as $property => $value) {
            (new \ReflectionProperty(Newsletter::class, $property))->setValue($controller, $value);
        }

        $method = new \ReflectionMethod(Newsletter::class, 'processContactDataFields');
        $this->assertTrue($method->invoke($controller, 'a@example.com', $client, 1));
    }

    public static function dataFieldsProvider(): array
    {
        return [
            'unlisted field dropped' => [
                'FIRSTNAME, LOYALTYTIER',
                ['FIRSTNAME' => 'x', 'LIFETIMEVALUE' => 'x'],
                ['FIRSTNAME'],
            ],
            'empty allow-list writes nothing' => ['', ['LIFETIMEVALUE' => 'x'], []],
            'null allow-list writes nothing' => [null, ['LIFETIMEVALUE' => 'x'], []],
        ];
    }
}
