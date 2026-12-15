<?php

namespace Arkitecht\Gryphon\Tests\Unit;

use Arkitecht\Gryphon\GryphonService;
use Arkitecht\Gryphon\Services\CertifyContactService;
use Arkitecht\Gryphon\SOAP\CertifyContact;

/**
 * Helpers for exercising CertifyContactService against canned SOAP responses.
 *
 * The mocked client still loads the WSDL from the Gryphon test endpoint (so responses are mapped
 * onto the SOAP classes); only the network send is stubbed.
 */
trait MocksCertifyResponses
{
    /**
     * Requests sent through mocked clients, as ['request' => xml, 'location' => url].
     */
    protected array $soapRequests = [];

    /**
     * Build a GryphonService whose certify() service returns $mockResponse instead of hitting the network.
     */
    public function mockCertifyResponse(string $mockResponse, ?GryphonService $service = null): GryphonService
    {
        $service ??= new GryphonService('TEST', false);
        $service->certify()->setClient($this->mockCertifyClient($mockResponse));

        return $service;
    }

    /**
     * A CertifyContact client whose network send returns $mockResponse and records the outgoing request.
     */
    public function mockCertifyClient(string $mockResponse, int $expectedCalls = 1): CertifyContact
    {
        $soapClient = $this->getMockBuilder(CertifyContact::class)
            ->setConstructorArgs([
                [
                    'trace'      => true,
                    'location'   => CertifyContactService::TEST_ENDPOINT,
                    'keep_alive' => false,
                ],
                CertifyContactService::TEST_ENDPOINT . '?wsdl',
            ])
            ->onlyMethods(['sendRequest'])
            ->getMock();

        $soapClient->expects($this->exactly($expectedCalls))
            ->method('sendRequest')
            ->willReturnCallback(function (string $request, string $location) use ($mockResponse) {
                $this->soapRequests[] = ['request' => $request, 'location' => $location];

                return $mockResponse;
            });

        return $soapClient;
    }

    /**
     * The XML of the most recent request sent through a mocked client.
     */
    protected function lastSoapRequest(): string
    {
        $this->assertNotEmpty($this->soapRequests, 'No SOAP request was sent');

        return end($this->soapRequests)['request'];
    }

    /**
     * Text content of every element in the last request with the given local name (namespace ignored).
     */
    protected function requestValues(string $localName): array
    {
        $dom = new \DOMDocument();
        $dom->loadXML($this->lastSoapRequest());
        $xpath = new \DOMXPath($dom);

        $values = [];
        foreach ($xpath->query("//*[local-name()='{$localName}']") as $node) {
            $values[] = $node->textContent;
        }

        return $values;
    }

    /**
     * Build a certifyContactResponse envelope.
     *
     * @param string      $channelType   ChannelType constant (Phone, Text, Email)
     * @param string|null $element       Details element name: phoneNumber, textAddress or emailAddress; null for none
     * @param array       $details       Each: ['value' => ..., 'status' => 0, 'error' => 0, 'statusText' => ?, 'results' => [name => value]]
     * @param int         $channelStatus cInfo channelStatus
     * @param string|null $channelText   cInfo channelText
     * @param bool        $withChannel   false to omit cInfo entirely
     */
    protected function certifyResponseXml(
        string  $channelType,
        ?string $element,
        array   $details = [],
        int     $channelStatus = 0,
        ?string $channelText = null,
        bool    $withChannel = true,
        int     $statusCode = 0,
        string  $statusText = 'Successful'
    ): string
    {
        $detailXml = '';
        foreach ($details as $detail) {
            $detailXml .= "<ns1:{$element}>";
            $detailXml .= '<ns1:value>' . htmlspecialchars($detail['value']) . '</ns1:value>';
            $detailXml .= '<ns1:status>' . ($detail['status'] ?? 0) . '</ns1:status>';
            if (isset($detail['statusText'])) {
                $detailXml .= '<ns1:statusText>' . htmlspecialchars($detail['statusText']) . '</ns1:statusText>';
            }
            $detailXml .= '<ns1:error>' . ($detail['error'] ?? 0) . '</ns1:error>';
            $detailXml .= '<ns1:country>' . ($detail['country'] ?? 'USA') . '</ns1:country>';
            foreach ($detail['results'] ?? [] as $name => $value) {
                $detailXml .= "<ns1:results><ns1:name>{$name}</ns1:name><ns1:value>{$value}</ns1:value></ns1:results>";
            }
            $detailXml .= "</ns1:{$element}>";
        }

        $channelXml = '';
        if ($withChannel) {
            $channelXml = '<ns1:cInfo>'
                . "<ns1:channelType>{$channelType}</ns1:channelType>"
                . "<ns1:channelStatus>{$channelStatus}</ns1:channelStatus>"
                . ($channelText !== null ? '<ns1:channelText>' . htmlspecialchars($channelText) . '</ns1:channelText>' : '')
                . $detailXml
                . '</ns1:cInfo>';
        }

        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
    <soapenv:Header/>
    <soapenv:Body>
        <ns1:certifyContactResponse xmlns:ns1="http://webservices.gryphonnetworks.com/certify">
            <ns1:statusCode>{$statusCode}</ns1:statusCode>
            <ns1:statusText>{$statusText}</ns1:statusText>
            <ns1:certifyDate>2026-11-12T22:08:24.903+00:00</ns1:certifyDate>
            {$channelXml}
        </ns1:certifyContactResponse>
    </soapenv:Body>
</soapenv:Envelope>
XML;
    }
}
