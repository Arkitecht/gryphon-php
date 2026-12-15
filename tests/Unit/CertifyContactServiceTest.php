<?php

namespace Arkitecht\Gryphon\Tests\Unit;

use Arkitecht\Gryphon\Classes\CanContactResponse;
use Arkitecht\Gryphon\GryphonService;
use Arkitecht\Gryphon\Services\CertifyContactService;
use Arkitecht\Gryphon\SOAP\CertifyChannelResp;
use Arkitecht\Gryphon\SOAP\CertifyContact;
use Arkitecht\Gryphon\SOAP\ChannelType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CertifyContactServiceTest extends TestCase
{
    use MocksCertifyResponses;

    /**
     * [single method, list method, channel type, response element, two sample values]
     */
    public static function channelProvider(): array
    {
        return [
            'call'  => ['canCall', 'canCallList', ChannelType::CALL, 'phoneNumber', ['4105551212', '4105551213']],
            'text'  => ['canText', 'canTextList', ChannelType::TEXT, 'textAddress', ['4105551214', '4105551215']],
            'email' => ['canEmail', 'canEmailList', ChannelType::EMAIL, 'emailAddress', ['one@test.com', 'two@test.com']],
        ];
    }

    // ---------------------------------------------------------------------
    // Response mapping
    // ---------------------------------------------------------------------

    #[Test]
    #[DataProvider('channelProvider')]
    public function single_lookup_returns_contactable_response($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse(
            $this->certifyResponseXml($type, $element, [['value' => $values[0], 'status' => 0]])
        );

        $response = $service->certify()->$single($values[0]);

        $this->assertInstanceOf(CanContactResponse::class, $response);
        $this->assertSame($type, $response->type);
        $this->assertSame($values[0], $response->value);
        $this->assertTrue($response->canContact());
        $this->assertFalse($response->isError());
        $this->assertNull($response->error());
        $this->assertInstanceOf(CertifyChannelResp::class, $response->channel());
        $this->assertSame($type, $response->channel()->getChannelType());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function list_lookup_returns_a_response_per_requested_value($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml($type, $element, [
            ['value' => $values[0], 'status' => 0],
            ['value' => $values[1], 'status' => 1],
        ]));

        $responses = $service->certify()->$list($values);

        $this->assertSame($values, array_map('strval', array_keys($responses)));
        $this->assertTrue($responses[ $values[0] ]->canContact());
        $this->assertFalse($responses[ $values[1] ]->canContact());
        $this->assertTrue($responses[ $values[1] ]->cannotContact());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function verbose_results_are_mapped($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml($type, $element, [
            ['value' => $values[0], 'status' => 1, 'results' => ['certstatus' => 0, 'federal' => 1]],
        ]));

        $response = $service->certify()->$single($values[0], true);

        $this->assertTrue($response->isVerbose());
        $this->assertFalse($response->canContact());
        $this->assertTrue($response->isPermanent());
        $this->assertCount(2, $response->response()->getResults());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function details_status_text_is_used_for_error($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml($type, $element, [
            ['value' => $values[0], 'status' => 135, 'error' => 1, 'statusText' => 'Detail level error'],
        ], 135, 'Channel level error'));

        $response = $service->certify()->$single($values[0]);

        $this->assertTrue($response->isError());
        $this->assertSame('Detail level error', $response->error());
    }

    public static function errorFlagProvider(): array
    {
        $cases = [];
        foreach (self::channelProvider() as $name => $channel) {
            $cases["{$name}, status 0"] = [...$channel, 0, true];
            $cases["{$name}, status 1"] = [...$channel, 1, false];
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('errorFlagProvider')]
    public function returned_error_flag_is_an_error_at_any_status($single, $list, $type, $element, $values, $status, $canContact)
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml($type, $element, [
            ['value' => $values[0], 'status' => $status, 'error' => 1, 'statusText' => 'Flagged by Gryphon'],
        ]));

        $response = $service->certify()->$single($values[0]);

        $this->assertTrue($response->isError());
        $this->assertSame('Flagged by Gryphon', $response->error());
        $this->assertSame($canContact, $response->canContact());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function cannot_contact_without_error_flag_is_not_an_error($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml($type, $element, [
            ['value' => $values[0], 'status' => 1, 'error' => 0, 'statusText' => 'Do not contact'],
        ], 1, 'Channel text'));

        $response = $service->certify()->$single($values[0]);

        $this->assertFalse($response->canContact());
        $this->assertFalse($response->isError());
        $this->assertNull($response->error());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function error_without_any_text_returns_null_message($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml($type, $element, [
            ['value' => $values[0], 'status' => 135, 'error' => 1],
        ], 135));

        $response = $service->certify()->$single($values[0]);

        $this->assertTrue($response->isError());
        $this->assertNull($response->response()->getStatusText());
        $this->assertNull($response->channel()->getChannelText());
        $this->assertNull($response->error());
    }

    #[Test]
    public function email_error_falls_back_to_channel_text()
    {
        $xml = <<<XML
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

        $response = $this->mockCertifyResponse($xml)->certify()->canEmail('0.YOUSOFOOSO.0@GMAIL.COM', true);

        $this->assertTrue($response->isError());
        $this->assertFalse($response->canContact());
        $this->assertSame('Invalid or missing parameter', $response->error());
        $this->assertSame(135, $response->channel()->getChannelStatus());
        $this->assertSame(1, $response->response()->getError());
    }

    #[Test]
    public function email_lookup_is_case_insensitive()
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::EMAIL, 'emailAddress', [
            ['value' => 'MIXED.Case@TEST.COM', 'status' => 0],
        ]));

        $responses = $service->certify()->canEmailList([' mixed.case@test.com']);

        $this->assertSame([' mixed.case@test.com'], array_keys($responses));
        $response = $responses[' mixed.case@test.com'];
        $this->assertTrue($response->canContact());
        $this->assertSame('MIXED.Case@TEST.COM', $response->value);
    }

    #[Test]
    public function phone_lookup_is_case_and_format_sensitive()
    {
        // Values that Gryphon returns in a different form than requested don't match, so the requested
        // value gets a synthesized response and the returned value is kept under its own key.
        $service = $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::CALL, 'phoneNumber', [
            ['value' => '4105551212', 'status' => 0],
        ]));

        $responses = $service->certify()->canCallList(['410-555-1212']);

        $this->assertSame(['410-555-1212', '4105551212'], array_map('strval', array_keys($responses)));
        $this->assertFalse($responses['410-555-1212']->canContact());
        $this->assertTrue($responses['4105551212']->canContact());
    }

    // ---------------------------------------------------------------------
    // Values Gryphon doesn't return
    // ---------------------------------------------------------------------

    #[Test]
    #[DataProvider('channelProvider')]
    public function missing_value_gets_channel_error_response($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse(
            $this->certifyResponseXml($type, $element, [], 135, 'Invalid or missing parameter')
        );

        $response = $service->certify()->$single($values[0]);

        $this->assertSame($values[0], $response->value);
        $this->assertSame($type, $response->type);
        $this->assertFalse($response->canContact());
        $this->assertTrue($response->isError());
        $this->assertSame(CertifyContactService::MISSING_FROM_RESPONSE, $response->error());
        $this->assertSame('Missing from response', $response->response()->getStatusText());
        $this->assertSame('Invalid or missing parameter', $response->channel()->getChannelText());
        $this->assertSame(135, $response->response()->getStatus());
        $this->assertSame(1, $response->response()->getError());
        $this->assertSame(135, $response->channel()->getChannelStatus());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function missing_value_without_channel_is_not_contactable($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse(
            $this->certifyResponseXml($type, $element, [], withChannel: false)
        );

        $response = $service->certify()->$single($values[0]);

        $this->assertFalse($response->canContact());
        $this->assertSame(1, $response->response()->getStatus());
        $this->assertSame(CertifyContactService::MISSING_FROM_RESPONSE, $response->response()->getStatusText());
        $this->assertNull($response->channel());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function missing_value_uses_top_level_status_without_channel($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse(
            $this->certifyResponseXml($type, $element, [], withChannel: false, statusCode: 7, statusText: 'Request failed')
        );

        $response = $service->certify()->$single($values[0]);

        $this->assertFalse($response->canContact());
        $this->assertTrue($response->isError());
        $this->assertSame(7, $response->response()->getStatus());
        $this->assertSame(CertifyContactService::MISSING_FROM_RESPONSE, $response->error());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function list_fills_in_only_the_missing_values($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse(
            $this->certifyResponseXml($type, $element, [['value' => $values[0], 'status' => 0]], 0, 'Partial')
        );

        $responses = $service->certify()->$list($values);

        $this->assertCount(2, $responses);
        $this->assertTrue($responses[ $values[0] ]->canContact());
        $this->assertFalse($responses[ $values[1] ]->canContact());
        $this->assertSame(1, $responses[ $values[1] ]->response()->getStatus());
        $this->assertSame(CertifyContactService::MISSING_FROM_RESPONSE, $responses[ $values[1] ]->response()->getStatusText());
        $this->assertNull($responses[ $values[0] ]->response()->getStatusText());
    }

    #[Test]
    public function missing_value_uses_matching_channel_when_several_are_returned()
    {
        $xml = str_replace(
            '<ns1:cInfo>',
            '<ns1:cInfo><ns1:channelType>Phone</ns1:channelType><ns1:channelStatus>99</ns1:channelStatus><ns1:channelText>Other channel</ns1:channelText></ns1:cInfo><ns1:cInfo>',
            $this->certifyResponseXml(ChannelType::EMAIL, 'emailAddress', [], 135, 'Email channel')
        );

        $response = $this->mockCertifyResponse($xml)->certify()->canEmail('a@test.com');

        $this->assertSame(135, $response->response()->getStatus());
        $this->assertSame('Email channel', $response->channel()->getChannelText());
        $this->assertSame(ChannelType::EMAIL, $response->channel()->getChannelType());
    }

    // ---------------------------------------------------------------------
    // Outgoing request
    // ---------------------------------------------------------------------

    #[Test]
    #[DataProvider('channelProvider')]
    public function request_contains_license_channel_and_values($single, $list, $type, $element, $values)
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml($type, $element));

        $service->certify()->$list($values);

        $this->assertSame(['TEST'], $this->requestValues('licenseID'));
        $this->assertSame([$type], $this->requestValues('channelType'));
        $this->assertSame($values, $this->requestValues('value'));
        $this->assertCount(1, $this->requestValues($element));
        $this->assertSame(CertifyContactService::TEST_ENDPOINT, end($this->soapRequests)['location']);
    }

    #[Test]
    public function request_omits_verbose_and_campaign_by_default()
    {
        $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::CALL, 'phoneNumber'))
            ->certify()->canCallList(['4105551212']);

        $this->assertSame([], $this->requestValues('verbose'));
        $this->assertSame([], $this->requestValues('campaignName'));
        $this->assertSame([], $this->requestValues('preferenceName'));
    }

    #[Test]
    public function request_sets_verbose_flag()
    {
        $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::CALL, 'phoneNumber'))
            ->certify()->canCallList(['4105551212'], true);

        $this->assertSame(['1'], $this->requestValues('verbose'));
    }

    #[Test]
    public function request_sets_campaign_name()
    {
        $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::CALL, 'phoneNumber'))
            ->certify('Spring Campaign')->canCallList(['4105551212']);

        $this->assertSame(['Spring Campaign'], $this->requestValues('campaignName'));
    }

    #[Test]
    public function campaign_is_cleared_by_calling_certify_without_one()
    {
        $service = new GryphonService('TEST', false);
        $service->certify('Spring Campaign');
        $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::CALL, 'phoneNumber'), $service)
            ->certify()->canCallList(['4105551212']);

        $this->assertSame([], $this->requestValues('campaignName'));
    }

    #[Test]
    public function request_has_no_nil_elements()
    {
        $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::EMAIL, 'emailAddress'))
            ->certify()->canEmailList(['a@test.com']);

        $this->assertStringNotContainsString('xsi:nil', $this->lastSoapRequest());
    }

    #[Test]
    #[DataProvider('channelProvider')]
    public function request_includes_preferences($single, $list, $type, $element, $values)
    {
        $gryphon = new GryphonService('TEST', false);
        $service = new class($gryphon) extends CertifyContactService {
            public function certifyWithPreferences(string $type, array $values, array $preferences)
            {
                return $this->makeCertifyContactRequest($type, $values, false, $preferences);
            }
        };
        $service->setClient($this->mockCertifyClient($this->certifyResponseXml($type, $element)));

        $service->certifyWithPreferences($type, $values, ['Marketing', 'Billing']);

        $this->assertSame(['Marketing', 'Billing'], $this->requestValues('preferenceName'));
        $this->assertSame($values, $this->requestValues('value'));
    }

    // ---------------------------------------------------------------------
    // Client handling
    // ---------------------------------------------------------------------

    #[Test]
    public function client_is_shared_with_gryphon_service()
    {
        $service = $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::CALL, 'phoneNumber', [
            ['value' => '4105551212'],
        ]));

        $service->certify()->canCall('4105551212');

        $this->assertSame($this->lastSoapRequest(), $service->getLastRequest());
        $this->assertSame($this->lastSoapRequest(), $service->certify()->getLastRequest());
        $this->assertStringContainsString('4105551212', $service->getLastResponse());
        $this->assertSame($service->getLastResponse(), $service->certify()->getLastResponse());
    }

    #[Test]
    public function debug_prints_request_and_response()
    {
        $service = (new GryphonService('TEST', false))->setDebug();
        $this->mockCertifyResponse($this->certifyResponseXml(ChannelType::CALL, 'phoneNumber', [
            ['value' => '4105551212'],
        ]), $service);

        $this->expectOutputRegex('/REQUEST.*licenseID.*RESPONSE.*certifyContactResponse/s');

        $service->certify()->canCall('4105551212');
    }

    public static function clientOptionsProvider(): array
    {
        return [
            'test'          => [false, false, CertifyContactService::TEST_ENDPOINT, true],
            'test + debug'  => [false, true, CertifyContactService::TEST_ENDPOINT, true],
            'live'          => [true, false, CertifyContactService::LIVE_ENDPOINT, false],
            'live + debug'  => [true, true, CertifyContactService::LIVE_ENDPOINT, true],
        ];
    }

    #[Test]
    #[DataProvider('clientOptionsProvider')]
    public function client_options_depend_on_live_and_debug($live, $debug, $endpoint, $trace)
    {
        $service = $this->exposedService((new GryphonService('TEST', $live))->setDebug($debug));

        $options = $service->exposedClientOptions();

        $this->assertSame($endpoint, $options['location']);
        $this->assertFalse($options['keep_alive']);
        $this->assertSame($trace, $options['trace'] ?? false);
        $this->assertSame($endpoint . '?wsdl', $service->exposedWsdl());
    }

    #[Test]
    public function make_client_uses_injected_client_until_cleared()
    {
        $service = $this->exposedService(new GryphonService('TEST', false));
        $mock = $this->mockCertifyClient('', 0);

        $service->setClient($mock);
        $this->assertSame($mock, $service->exposedMakeClient());

        $service->setClient(null);
        $client = $service->exposedMakeClient();
        $this->assertInstanceOf(CertifyContact::class, $client);
        $this->assertNotSame($mock, $client);
    }

    #[Test]
    public function soap_client_strips_nil_elements_before_sending()
    {
        $client = $this->mockCertifyClient('<response/>');
        $request = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<env:Envelope xmlns:env="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <env:Body>
    <keep>value</keep>
    <dropTrue xsi:nil="true"/>
    <dropOne xsi:nil="1"/>
    <keepFalse xsi:nil="false">x</keepFalse>
  </env:Body>
</env:Envelope>
XML;

        $response = $client->__doRequest($request, 'https://example.test', 'certify', SOAP_1_1);

        $this->assertSame('<response/>', $response);
        $sent = $this->lastSoapRequest();
        $this->assertStringContainsString('<keep>value</keep>', $sent);
        $this->assertStringContainsString('keepFalse', $sent);
        $this->assertStringNotContainsString('dropTrue', $sent);
        $this->assertStringNotContainsString('dropOne', $sent);
        $this->assertSame($sent, $client->__getLastRequest());
    }

    private function exposedService(GryphonService $gryphon): CertifyContactService
    {
        return new class($gryphon) extends CertifyContactService {
            public function exposedClientOptions(): array
            {
                return $this->clientOptions();
            }

            public function exposedWsdl(): string
            {
                return $this->wsdl();
            }

            public function exposedMakeClient(): CertifyContact
            {
                return $this->makeClient();
            }
        };
    }
}
