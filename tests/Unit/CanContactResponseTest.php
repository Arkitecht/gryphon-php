<?php

namespace Arkitecht\Gryphon\Tests\Unit;

use Arkitecht\Gryphon\Classes\CanContactResponse;
use Arkitecht\Gryphon\GryphonService;
use Arkitecht\Gryphon\Services\Service;
use Arkitecht\Gryphon\SOAP\CertificationDetails;
use Arkitecht\Gryphon\SOAP\CertificationResults;
use Arkitecht\Gryphon\SOAP\CertifyContact;
use Arkitecht\Gryphon\SOAP\ChannelType;
use PHPUnit\Framework\TestCase;

class CanContactResponseTest extends TestCase
{
    use MocksCertifyResponses;

    /** @test */
    function does_return_can_contact()
    {
        $response = new CertificationDetails('test@test.com', 0, 0, 'USA');

        $canContactResponse = new CanContactResponse('test@test.com', ChannelType::EMAIL, $response);
        $this->assertTrue($canContactResponse->canContact());
        $this->assertFalse($canContactResponse->cannotContact());
    }

    /** @test */
    function does_return_cannot_contact()
    {
        $response = new CertificationDetails('test@test.com', 1, 0, 'USA');

        $canContactResponse = new CanContactResponse('test@test.com', ChannelType::EMAIL, $response);
        $this->assertFalse($canContactResponse->canContact());
        $this->assertTrue($canContactResponse->cannotContact());
    }

    /** @test */
    function does_not_return_is_permanent_when_not_verbose_and_no_results()
    {
        $response = new CertificationDetails('test@test.com', 1, 0, 'USA');
        $response->setResults([]);

        $canContactResponse = new CanContactResponse('test@test.com', ChannelType::EMAIL, $response, false);
        $this->assertFalse($canContactResponse->isVerbose());
        $this->assertFalse($canContactResponse->canContact());
        $this->assertFalse($canContactResponse->isPermanent());
        $this->assertTrue($canContactResponse->isTemporary());
    }

    /**
     * @test
     * @dataProvider permanentProvider
     */
    function does_return_is_permanent($field)
    {
        print "Checking permanence on $field\n";

        $response = new CertificationDetails('test@test.com', 1, 0, 'USA');
        $response->setResults([
            new CertificationResults($field, 1),
        ]);

        $canContactResponse = new CanContactResponse('test@test.com', ChannelType::EMAIL, $response, true);
        $this->assertTrue($canContactResponse->isVerbose());
        $this->assertFalse($canContactResponse->canContact());
        $this->assertTrue($canContactResponse->isPermanent());
        $this->assertFalse($canContactResponse->isTemporary());
    }

    /**
     * @test
     * @dataProvider permanentProvider
     */
    function does_return_is_permanent_without_verbose($field)
    {
        print "Checking permanence on $field\n";

        $response = new CertificationDetails('test@test.com', 1, 0, 'USA');
        $response->setResults([
            new CertificationResults($field, 1),
        ]);

        $canContactResponse = new CanContactResponse('test@test.com', ChannelType::EMAIL, $response, false);
        $this->assertFalse($canContactResponse->isVerbose());
        $this->assertFalse($canContactResponse->canContact());
        $this->assertTrue($canContactResponse->isPermanent());
        $this->assertFalse($canContactResponse->isTemporary());
    }

    function permanentProvider()
    {
        $results = [];
        foreach (CanContactResponse::PERMANENT_RESULTS as $result) {
            $results[] = [$result];
        }

        return $results;
    }

    /** @test */
    function does_return_is_temporary()
    {
        $response = new CertificationDetails('test@test.com', 1, 0, 'USA');
        $response->setResults([
            new CertificationResults('certstatus', 0),
            new CertificationResults('curfew', 1),
            new CertificationResults('special', 1),
        ]);

        $canContactResponse = new CanContactResponse('test@test.com', ChannelType::EMAIL, $response, true);
        $this->assertTrue($canContactResponse->isVerbose());
        $this->assertFalse($canContactResponse->canContact());
        $this->assertFalse($canContactResponse->isPermanent());
        $this->assertTrue($canContactResponse->isTemporary());
    }

    /** @test */
    function does_return_is_error()
    {
        $mockXmlResponse = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
	<soapenv:Header/>
	<soapenv:Body>
		<ns1:certifyContactResponse xmlns:ns1="http://webservices.gryphonnetworks.com/certify">
			<ns1:statusCode>0</ns1:statusCode>
			<ns1:statusText>Successful</ns1:statusText>
			<ns1:certifyDate>2026-11-12T22:08:24.903+00:00</ns1:certifyDate>
			<ns1:cInfo>
				<ns1:channelType>Email</ns1:channelType>
				<ns1:channelStatus>135</ns1:channelStatus>
				<ns1:channelText>Invalid or missing parameter</ns1:channelText>
				<ns1:emailAddress>
					<ns1:value>0.YOUSOFOOSO.0@GMAIL.COM</ns1:value>
					<ns1:status>135</ns1:status>
					<ns1:error>1</ns1:error>
					<ns1:country>USA</ns1:country>
				</ns1:emailAddress>
			</ns1:cInfo>
		</ns1:certifyContactResponse>
	</soapenv:Body>
</soapenv:Envelope>
XML;

        $service = $this->mockCertifyResponse($mockXmlResponse);
        $response = $service->certify()->canEmail('0.YOUSOFOOSO.0@GMAIL.COM');

        $this->assertInstanceOf(CanContactResponse::class, $response);
        $this->assertTrue($response->isError());
        $this->assertEquals('Invalid or missing parameter', $response->error());

    }

    /** @test */
    function does_return_sms_error()
    {
        $mockXmlResponse = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
	<soapenv:Header/>
	<soapenv:Body>
		<ns1:certifyContactResponse xmlns:ns1="http://webservices.gryphonnetworks.com/certify">
			<ns1:statusCode>0</ns1:statusCode>
			<ns1:statusText>Successful</ns1:statusText>
			<ns1:certifyDate>2026-11-12T22:08:24.903+00:00</ns1:certifyDate>
			<ns1:cInfo>
				<ns1:channelType>Text</ns1:channelType>
				<ns1:channelStatus>135</ns1:channelStatus>
				<ns1:channelText>Invalid or missing parameter</ns1:channelText>
				<ns1:textAddress>
					<ns1:value>4105551212</ns1:value>
					<ns1:status>135</ns1:status>
					<ns1:error>1</ns1:error>
					<ns1:country>USA</ns1:country>
				</ns1:textAddress>
			</ns1:cInfo>
		</ns1:certifyContactResponse>
	</soapenv:Body>
</soapenv:Envelope>
XML;

        $service = $this->mockCertifyResponse($mockXmlResponse);
        $response = $service->certify()->canText('4105551212');

        $this->assertInstanceOf(CanContactResponse::class, $response);
        $this->assertTrue($response->isError());
        $this->assertEquals('Invalid or missing parameter', $response->error());
    }

    /** @test */
    function does_return_sms_list_error()
    {
        $mockXmlResponse = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
	<soapenv:Header/>
	<soapenv:Body>
		<ns1:certifyContactResponse xmlns:ns1="http://webservices.gryphonnetworks.com/certify">
			<ns1:statusCode>0</ns1:statusCode>
			<ns1:statusText>Successful</ns1:statusText>
			<ns1:certifyDate>2026-12-10T15:48:52.561+00:00</ns1:certifyDate>
			<ns1:cInfo>
				<ns1:channelType>Text</ns1:channelType>
				<ns1:channelStatus>1</ns1:channelStatus>
				<ns1:textAddress>
					<ns1:value>4105049081</ns1:value>
					<ns1:campaignName/>
					<ns1:preferenceName>All</ns1:preferenceName>
					<ns1:status>1</ns1:status>
					<ns1:error>0</ns1:error>
					<ns1:country>USA</ns1:country>
				</ns1:textAddress>
			</ns1:cInfo>
			<ns1:cInfo>
				<ns1:channelType>Text</ns1:channelType>
				<ns1:channelStatus>1</ns1:channelStatus>
				<ns1:textAddress>
					<ns1:value>4105049576</ns1:value>
					<ns1:campaignName/>
					<ns1:preferenceName>All</ns1:preferenceName>
					<ns1:status>1</ns1:status>
					<ns1:error>0</ns1:error>
					<ns1:country>USA</ns1:country>
				</ns1:textAddress>
			</ns1:cInfo>
		</ns1:certifyContactResponse>
	</soapenv:Body>
</soapenv:Envelope>
XML;

        $service = $this->mockCertifyResponse($mockXmlResponse);
        $response = $service->certify()->canTextList(['4105551212', '4105551213']);

        $this->assertInstanceOf(CanContactResponse::class, $response['4105551212']);
        $this->assertTrue($response['4105551212']->isError());
        $this->assertEquals('Missing from response', $response['4105551212']->error());
    }
}
