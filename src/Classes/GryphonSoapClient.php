<?php

namespace Arkitecht\Gryphon\Classes;

class GryphonSoapClient extends \SoapClient
{
    private string $__cleanRequest;

    public function __doRequest(
        string $request,
        string $location,
        string $action,
        int    $version,
        bool   $oneWay = false
    ): ?string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->loadXML($request);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('xsi', 'http://www.w3.org/2001/XMLSchema-instance');

        // Find all elements with xsi:nil="true" or xsi:nil="1"
        $nilNodes = $xpath->query('//*[@xsi:nil="true" or @xsi:nil="1"]');

        foreach ($nilNodes as $node) {
            $node->parentNode?->removeChild($node);
        }

        $cleanRequest = $dom->saveXML();

        $this->__cleanRequest = $cleanRequest;

        return $this->sendRequest($cleanRequest, $location, $action, $version, $oneWay);
    }

    /**
     * Send the cleaned request over the wire. Separated out so tests can stub the network call.
     */
    protected function sendRequest(
        string $request,
        string $location,
        string $action,
        int    $version,
        bool   $oneWay = false
    ): ?string
    {
        return parent::__doRequest($request, $location, $action, $version, $oneWay);
    }

    public function __getLastRequest(): ?string
    {
        return $this->__cleanRequest ?? parent::__getLastRequest();
    }
}
