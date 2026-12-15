<?php

namespace Arkitecht\Gryphon\Tests;

use Arkitecht\Gryphon\SOAP\ChannelType;
use Faker\Factory;
use Faker\Provider\en_US\PhoneNumber;

class ContactTestRunner extends BaseTestRunner
{

    private function getFaker()
    {
        $faker = Factory::create();
        $faker->addProvider(new CleanPhoneNumberProvider($faker));

        return $faker;
    }

    private function getCleanPhoneNumber()
    {
        return $this->getFaker()->cleanPhoneNumber;

    }

    /**
     * @test
     */
    function can_add_phone_contact()
    {
        $number = $this->getCleanPhoneNumber();

        $response = $this->service->contact()->optOutFromCalls($number);
        $this->assertEquals([$number], $response);

        $canContact = $this->service->certify($this->getCampaign())->canCall($number);
        $this->assertEquals(false, $canContact->canContact());
    }

    /**
     * @test
     */
    function can_add_multiple_phone_contacts()
    {
        $numbers = [
            $this->getCleanPhoneNumber(),
            $this->getCleanPhoneNumber(),
            $this->getCleanPhoneNumber(),
            $this->getCleanPhoneNumber(),
            $this->getCleanPhoneNumber(),
        ];

        sleep(5);

        $response = $this->service->contact()->optOutFromCalls($numbers);
        $this->assertEquals($numbers, $response);

        $addResponse = $this->service->contact()->raw();

        foreach ($numbers as $number) {
            $canContact = $this->service->certify($this->getCampaign())->canCall($number);
            if ($canContact->canContact()) {
                print "Testing Can call {$number}: " . ($canContact->canContact() ? 'Yes' : 'No') . "\n";

                print_r($numbers);
                print_r($addResponse);

                print_r($canContact->response());
                print  $this->service->getLastRequest();
                print  $this->service->getLastResponse();

                exit();
            }
            $this->assertEquals(false, $canContact->canContact());
        }
    }

    /**
     * @test
     */
    function can_add_text_contact($number = '')
    {
        $number = '4105551213';

        $response = $this->service->contact()->optOutFromCalls('4105551213');
        $this->assertEquals([$number], $response);
    }

    /**
     * @test
     */
    function can_get_contact()
    {
        $number = '4105551213';
        try {
            $response = $this->service->contact($this->getCampaign())->getContact(ChannelType::CALL, '4105551213');
            print_r($response);
        } catch (\Exception $e) {
            print $e->getMessage();
        }

        print $this->service->getLastRequest();
        print $this->service->getLastResponse();
    }

    /** @test */
    function can_confirm_no_contact()
    {
        $number = '4107532047';
        $canContact = $this->service->certify($this->getCampaign())->canCall($number);
        $this->assertEquals(false, $canContact->canContact());
        print "Testing Can call {$number}: " . ($canContact->canContact() ? 'Yes' : 'No') . "\n";
    }

}

class CleanPhoneNumberProvider extends PhoneNumber
{
    public function cleanPhoneNumber()
    {
        return static::numerify($this->generator->parse('410#######'));
    }
}
