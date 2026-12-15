<?php

namespace Arkitecht\Gryphon\Services;

use Arkitecht\Gryphon\Classes\CanContactResponse;
use Arkitecht\Gryphon\SOAP\CertificationDetails;
use Arkitecht\Gryphon\SOAP\CertifyChannelInfo;
use Arkitecht\Gryphon\SOAP\CertifyChannelResp;
use Arkitecht\Gryphon\SOAP\CertifyContact;
use Arkitecht\Gryphon\SOAP\CertifyContactRequest;
use Arkitecht\Gryphon\SOAP\CertifyContactResponse;
use Arkitecht\Gryphon\SOAP\CertifyPreferenceValue;
use Arkitecht\Gryphon\SOAP\ChannelType;
use Arkitecht\Gryphon\SOAP\RequestInfo;

class CertifyContactService extends Service
{
    const LIVE_ENDPOINT = 'https://websvcs.gryphon.ai/CoreServices40/services/CertifyContact';
    const TEST_ENDPOINT = 'https://testwebsvcs.gryphon.ai/CoreServices40/services/CertifyContact';
    const MISSING_FROM_RESPONSE = 'Missing from response';

    /**
     * A client to use instead of building one per request (e.g. a mock in tests).
     */
    protected ?CertifyContact $injected_client = null;

    public function setClient(?CertifyContact $client)
    {
        $this->injected_client = $client;

        return $this;
    }

    public function canCallList(array $ptns, $verbose = false): array
    {
        $response = $this->makeCanCallRequest($ptns, $verbose);

        return $this->buildContactResponses(ChannelType::CALL, $ptns, $response, $verbose);
    }

    public function canCall($ptn, $verbose = false): CanContactResponse
    {
        $response = $this->canCallList([$ptn], $verbose);

        return $response[ $ptn ];
    }

    public function canTextList(array $ptns, $verbose = false): array
    {
        $response = $this->makeCanTextRequest($ptns, $verbose);

        return $this->buildContactResponses(ChannelType::TEXT, $ptns, $response, $verbose);
    }

    public function canText($ptn, $verbose = false): CanContactResponse
    {
        $response = $this->canTextList([$ptn], $verbose);

        return $response[ $ptn ];
    }

    public function canEmailList(array $emails, $verbose = false): array
    {
        $response = $this->makeCanEmailRequest($emails, $verbose);

        return $this->buildContactResponses(ChannelType::EMAIL, $emails, $response, $verbose);
    }

    public function canEmail($email, $verbose = false): CanContactResponse
    {
        $response = $this->canEmailList([$email], $verbose);

        return $response[ $email ];
    }

    /**
     * Map a certify response to CanContactResponses keyed by the values that were requested.
     *
     * Values Gryphon returned but that weren't requested are keyed by the returned value. Requested
     * values Gryphon returned no entry for (e.g. a channel-level error) get a synthesized error response
     * with the channel's status, a statusText of MISSING_FROM_RESPONSE, and are never contactable.
     *
     * @return CanContactResponse[]
     */
    protected function buildContactResponses(string $type, array $requested, CertifyContactResponse $response, bool $verbose): array
    {
        $returned = [];
        $channel = null;
        foreach ($response->getCInfo() ?? [] as $cinfo) {
            if (!$channel || $cinfo->getChannelType() == $type) {
                $channel = $cinfo;
            }
            foreach ($this->channelDetails($type, $cinfo) as $details) {
                $returned[ $this->normalizeValue($type, $details->getValue()) ] = [$details, $cinfo];
            }
        }

        $responses = [];
        foreach ($requested as $value) {
            $key = $this->normalizeValue($type, $value);
            if (isset($returned[ $key ])) {
                [$details, $cinfo] = $returned[ $key ];
                unset($returned[ $key ]);
            } else {
                $details = $this->missingDetails($value, $response, $channel);
                $cinfo = $channel;
            }
            $responses[ $value ] = new CanContactResponse((string)$details->getValue(), $type, $details, $verbose, $cinfo);
        }

        foreach ($returned as [$details, $cinfo]) {
            $responses[ $details->getValue() ] = new CanContactResponse((string)$details->getValue(), $type, $details, $verbose, $cinfo);
        }

        return $responses;
    }

    /**
     * @return CertificationDetails[]
     */
    protected function channelDetails(string $type, CertifyChannelResp $cinfo): array
    {
        $details = match ($type) {
            ChannelType::CALL  => $cinfo->getPhoneNumber(),
            ChannelType::TEXT  => $cinfo->getTextAddress(),
            ChannelType::EMAIL => $cinfo->getEmailAddress(),
            default            => null,
        };

        return $details ?? [];
    }

    protected function normalizeValue(string $type, $value): string
    {
        $value = trim((string)$value);

        return $type == ChannelType::EMAIL ? strtolower($value) : $value;
    }

    protected function missingDetails($value, CertifyContactResponse $response, ?CertifyChannelResp $channel): CertificationDetails
    {
        $status = $channel?->getChannelStatus() ?: $response->getStatusCode() ?: 1;
        $details = new CertificationDetails((string)$value, $status, 1, null);
        $details->setStatusText(self::MISSING_FROM_RESPONSE);

        return $details;
    }

    protected function clientOptions(): array
    {
        $options = [
            'location'   => $this->isLive() ? self::LIVE_ENDPOINT : self::TEST_ENDPOINT,
            'keep_alive' => false,
        ];

        if (!$this->isLive() || $this->debug()) {
            $options['trace'] = true;
        }

        return $options;
    }

    protected function wsdl(): string
    {
        return ($this->isLive() ? self::LIVE_ENDPOINT : self::TEST_ENDPOINT) . '?wsdl';
    }

    protected function makeClient(): CertifyContact
    {
        return $this->injected_client ?? new CertifyContact($this->clientOptions(), $this->wsdl());
    }

    protected function makeCertifyContactRequest(string $type, array $values, bool $verbose = false, array $preferences = []): CertifyContactResponse
    {
        $this->client = $client = $this->makeClient();
        $this->gryphon_service->setClient($client);

        $cinfo = new CertifyChannelInfo($type);
        if ($type == ChannelType::EMAIL) {
            $emails = new CertifyPreferenceValue($values);
            if ($preferences) {
                $emails->setPreferenceName($preferences);
            }
            $cinfo->setEmailAddress($emails);
        }

        if ($type == ChannelType::TEXT) {
            $textAddress = new CertifyPreferenceValue($values);
            if ($preferences) {
                $textAddress->setPreferenceName($preferences);
            }
            $cinfo->setTextAddress($textAddress);
        }

        if ($type == ChannelType::CALL) {
            $phoneNumber = new CertifyPreferenceValue($values);
            if ($preferences) {
                $phoneNumber->setPreferenceName($preferences);
            }
            $cinfo->setPhoneNumber($phoneNumber);
        }

        $rinfo = new RequestInfo();
        if ($verbose) {
            $rinfo->setVerbose(1);
        }
        if ($this->campaign) {
            $rinfo->setCampaignName($this->campaign);
        }

        $request = new CertifyContactRequest($this->getLicense(), $rinfo, $cinfo);
        $response = $client->certifyContact($request);

        if ($this->debug()) {
            print "-------------    REQUEST   --------------- \n";
            print $this->getLastRequest();
            print "------------------------------------------ \n\n";
            print "-------------    RESPONSE   -------------- \n";
            print $this->getLastResponse();
            print "------------------------------------------ \n\n";
        }

        return $response;
    }

    /**
     * @param array $ptns
     * @param mixed $verbose
     *
     * @return CertifyContactResponse
     */
    protected function makeCanCallRequest(array $ptns, bool $verbose = false): CertifyContactResponse
    {
        return $this->makeCertifyContactRequest(ChannelType::CALL, $ptns, $verbose);
    }

    /**
     * @param array $ptns
     * @param mixed $verbose
     *
     * @return CertifyContactResponse
     */
    protected function makeCanTextRequest(array $ptns, bool $verbose = false): CertifyContactResponse
    {
        return $this->makeCertifyContactRequest(ChannelType::TEXT, $ptns, $verbose);
    }

    /**
     * @param array $ptns
     * @param mixed $verbose
     *
     * @return CertifyContactResponse
     */
    protected function makeCanEmailRequest(array $emails, bool $verbose = false): CertifyContactResponse
    {
        return $this->makeCertifyContactRequest(ChannelType::EMAIL, $emails, $verbose);
    }
}
