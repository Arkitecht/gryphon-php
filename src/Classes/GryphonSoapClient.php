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

        $response = parent::__doRequest(
            $cleanRequest,
            $location,
            $action,
            $version,
            $oneWay
        );

        // Update __last_request so __getLastRequest() reflects the modified XML
        $this->__last_request = $cleanRequest;
        $this->__cleanRequest = $cleanRequest;

        return $response;
    }

    public function __getLastRequest(): ?string
    {
        return $this->__cleanRequest ?? parent::__getLastRequest();
    }
}
