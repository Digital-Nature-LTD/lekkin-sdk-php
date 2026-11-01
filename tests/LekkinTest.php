<?php

declare(strict_types=1);

namespace Lekkin\Sdk\Tests;

use InvalidArgumentException;
use Lekkin\Sdk\Environment;
use Lekkin\Sdk\Generated\Operations;
use Lekkin\Sdk\Lekkin;
use Lekkin\Sdk\LekkinException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LekkinTest extends TestCase
{
    private const CLUB = '11111111-1111-4111-8111-111111111111';
    private const FACILITY = '22222222-2222-4222-8222-222222222222';

    private static StubServer $stub;

    public static function setUpBeforeClass(): void
    {
        self::$stub = new StubServer();
    }

    public static function tearDownAfterClass(): void
    {
        self::$stub->stop();
    }

    private function client(string $apiKey = 'lk_test_abc'): Lekkin
    {
        return new Lekkin($apiKey, baseUrl: self::$stub->url);
    }

    // --- base URL -----------------------------------------------------------

    public function testALiveKeyCallsTheLiveApi(): void
    {
        self::assertSame('https://api.lekkin.app', (new Lekkin('lk_live_x'))->baseUrl);
    }

    public function testATestKeyCallsTheSandbox(): void
    {
        self::assertSame('https://api.sandbox.lekkin.app', (new Lekkin('lk_test_x'))->baseUrl);
    }

    public function testAnEnvironmentAgreeingWithTheKeyIsAccepted(): void
    {
        self::assertSame('https://api.sandbox.lekkin.app', (new Lekkin('lk_test_x', Environment::Sandbox))->baseUrl);
    }

    /** @return iterable<string, array{string, Environment}> */
    public static function mismatches(): iterable
    {
        yield 'live key in the sandbox' => ['lk_live_x', Environment::Sandbox];
        yield 'test key in live' => ['lk_test_x', Environment::Live];
    }

    #[DataProvider('mismatches')]
    public function testRefusesAKeyInTheOtherEnvironment(string $key, Environment $env): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot be used in');
        new Lekkin($key, $env);
    }

    public function testAnUnrecognisedKeyNeedsAnEnvironmentOrABaseUrl(): void
    {
        self::assertSame('https://api.lekkin.app', (new Lekkin('something', Environment::Live))->baseUrl);
        $this->expectException(InvalidArgumentException::class);
        new Lekkin('something');
    }

    public function testBaseUrlWinsWithoutItsTrailingSlash(): void
    {
        self::assertSame('https://api.lekkin.local', (new Lekkin('lk_live_x', baseUrl: 'https://api.lekkin.local/'))->baseUrl);
    }

    public function testNeedsAKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Lekkin('');
    }

    // --- requests -----------------------------------------------------------

    public function testSendsTheKeyAsABearerToken(): void
    {
        self::$stub->reply(['status' => 200, 'body' => ['id' => self::CLUB, 'name' => 'Riverside FC']]);
        $this->client('lk_test_secret')->getClub(self::CLUB);
        $req = self::$stub->lastRequest();
        self::assertSame('Bearer lk_test_secret', $req['headers']['authorization']);
        self::assertSame('application/json', $req['headers']['accept']);
    }

    public function testRoundTripsATypedRead(): void
    {
        self::$stub->reply(['status' => 200, 'body' => ['items' => [['id' => 'f1', 'status' => 'scheduled']]]]);
        $fixtures = $this->client()->listFixtures(self::CLUB, ['status' => 'scheduled', 'from' => '2026-10-01T00:00:00Z', 'teamId' => null]);
        $req = self::$stub->lastRequest();
        self::assertSame('GET', $req['method']);
        self::assertSame('/v1/clubs/' . self::CLUB . '/fixtures?status=scheduled&from=2026-10-01T00%3A00%3A00Z', $req['uri']);
        self::assertSame('scheduled', $fixtures['items'][0]['status']);
    }

    public function testSendsAJsonBodyOnAWriteAndReturnsThe201Body(): void
    {
        self::$stub->reply(['status' => 201, 'body' => ['id' => 'b1', 'status' => 'confirmed']]);
        $booking = $this->client()->bookFacility(self::CLUB, self::FACILITY, ['onDate' => '2026-10-12', 'startsAt' => '18:30', 'endsAt' => '19:30']);
        $req = self::$stub->lastRequest();
        self::assertSame('POST', $req['method']);
        self::assertSame('/v1/clubs/' . self::CLUB . '/facilities/' . self::FACILITY . '/bookings', $req['uri']);
        self::assertSame('application/json', $req['headers']['content-type']);
        self::assertSame(['onDate' => '2026-10-12', 'startsAt' => '18:30', 'endsAt' => '19:30'], json_decode($req['body'], true));
        self::assertSame('b1', $booking['id']);
    }

    public function testAsksForAWeeklyBookingAndReturnsTheHirersLink(): void
    {
        self::$stub->reply(['status' => 201, 'body' => ['weeks' => 7, 'totalPence' => 31500, 'linkUrl' => 'https://facility.lekkin.app/weekly/tok', 'paymentRequired' => true]]);
        $asked = $this->client()->requestWeeklyFacility(self::CLUB, self::FACILITY, [
            'fromDate' => '2026-11-07', 'toDate' => '2026-12-19', 'startsAt' => '10:00', 'endsAt' => '11:00',
            'name' => 'Walking Football Group', 'email' => 'organiser@example.com',
        ]);
        $req = self::$stub->lastRequest();
        self::assertSame('POST', $req['method']);
        self::assertSame('/v1/clubs/' . self::CLUB . '/facilities/' . self::FACILITY . '/weekly-requests', $req['uri']);
        self::assertSame(7, $asked['weeks']);
        self::assertSame('https://facility.lekkin.app/weekly/tok', $asked['linkUrl']);
        self::assertTrue($asked['paymentRequired']);
    }

    public function testEscapesPathParameters(): void
    {
        self::$stub->reply(['status' => 200, 'body' => new \stdClass()]);
        $this->client()->getClub('a/b c');
        self::assertSame('/v1/clubs/a%2Fb%20c', self::$stub->lastRequest()['uri']);
    }

    public function testRefusesAMissingPathParameterBeforeSendingAnything(): void
    {
        self::$stub->reply(['status' => 200, 'body' => new \stdClass()]);
        try {
            $this->client()->getClub('');
            self::fail('should have thrown');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('needs clubId', $e->getMessage());
        }
        self::assertFalse(self::$stub->hasRequest());
    }

    public function testHasAMethodForEveryOperationInTheSpec(): void
    {
        $spec = json_decode((string) file_get_contents(__DIR__ . '/../spec/openapi.json'), true);
        $ids = [];
        foreach ($spec['paths'] as $item) {
            foreach ($item as $op) {
                if (isset($op['operationId'])) {
                    $ids[] = $op['operationId'];
                }
            }
        }
        sort($ids);
        self::assertSame($ids, array_keys(Operations::ALL));
        foreach ($ids as $id) {
            self::assertTrue(method_exists(Lekkin::class, $id), $id);
        }
    }

    // --- errors -------------------------------------------------------------

    public function testMapsTheApiErrorBodyToALekkinException(): void
    {
        self::$stub->reply(['status' => 409, 'body' => ['statusCode' => 409, 'error' => 'Conflict', 'message' => 'That slot is already booked']]);
        try {
            $this->client()->bookFacility(self::CLUB, self::FACILITY, ['onDate' => '2026-10-12', 'startsAt' => '18:30', 'endsAt' => '19:30']);
            self::fail('should have thrown');
        } catch (LekkinException $e) {
            self::assertSame(409, $e->getStatus());
            self::assertSame(409, $e->getCode());
            self::assertSame('Conflict', $e->getError());
            self::assertSame('That slot is already booked', $e->getMessage());
            self::assertNull($e->getApiCode());
        }
    }

    public function testCarriesTheCodeThatTellsReasonsApart(): void
    {
        self::$stub->reply(['status' => 403, 'body' => ['statusCode' => 403, 'error' => 'Forbidden', 'message' => 'API access is not enabled for this club', 'code' => 'not_enabled']]);
        try {
            $this->client()->listTeams(self::CLUB);
            self::fail('should have thrown');
        } catch (LekkinException $e) {
            self::assertSame(403, $e->getStatus());
            self::assertSame('not_enabled', $e->getApiCode());
        }
    }

    public function testABodyThatIsNotJsonStillGivesAStatusAndAMessage(): void
    {
        self::$stub->reply(['status' => 502, 'raw' => 'Bad Gateway']);
        try {
            $this->client()->listFacilities(self::CLUB);
            self::fail('should have thrown');
        } catch (LekkinException $e) {
            self::assertSame(502, $e->getStatus());
            self::assertSame('Bad Gateway', $e->getBody());
            self::assertNotSame('', $e->getMessage());
        }
    }
}
