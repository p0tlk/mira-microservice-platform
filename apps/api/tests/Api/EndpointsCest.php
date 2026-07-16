<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\ApiTester;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

class EndpointsCest
{
    public function _before(ApiTester $I): void
    {
        $I->amBearerAuthenticated('test-user');
    }

    public function healthLive(ApiTester $I): void
    {
        $I->sendGet('/health/live');
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'status' => 'ok',
        ]);
        $I->seeHttpHeader('X-Content-Type-Options', 'nosniff');
        $I->seeHttpHeader('X-Frame-Options', 'DENY');
        $I->seeHttpHeader('Referrer-Policy', 'no-referrer');
    }

    public function healthReady(ApiTester $I): void
    {
        $I->sendGet('/health/ready');
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'status' => 'ok',
            'checks' => [
                'database' => 'ok',
                'redis'    => 'ok',
            ],
        ]);
    }

    public function healthRelay(ApiTester $I): void
    {
        $I->sendGet('/health/relay');
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'status' => 'ok',
            'checks' => [
                'database' => 'ok',
                'rabbitmq' => 'ok',
            ],
        ]);
    }

    public function createReportRequiresIdempotencyKey(ApiTester $I): void
    {
        $I->deleteHeader('Idempotency-Key');
        $this->sendJsonPost($I, '/report', ['url' => $this->uniqueWebsiteUrl()]);
        $I->seeResponseCodeIs(400);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'type'   => '/problems/http-400',
            'status' => 400,
            'detail' => 'Idempotency-Key header is required.',
        ]);
    }

    public function createReportRejectsInvalidIdempotencyKey(ApiTester $I): void
    {
        $I->haveHttpHeader('Idempotency-Key', 'not-a-uuid');
        $this->sendJsonPost($I, '/report', ['url' => $this->uniqueWebsiteUrl()]);
        $I->seeResponseCodeIs(400);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'type'   => '/problems/http-400',
            'status' => 400,
            'detail' => 'Idempotency-Key must be a valid UUID.',
        ]);
    }

    public function createReportRejectsUnsupportedContentType(ApiTester $I): void
    {
        $I->haveHttpHeader('Idempotency-Key', $this->newIdempotencyKey());
        $I->haveHttpHeader('Content-Type', 'text/plain');
        $I->sendPost('/report', ['url' => 'https://example.test']);
        $I->seeResponseCodeIs(415);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'type'   => '/problems/http-415',
            'status' => 415,
            'detail' => 'Content-Type must be application/json.',
        ]);
        $I->deleteHeader('Idempotency-Key');
        $I->deleteHeader('Content-Type');
    }

    public function createReportRejectsOversizedBody(ApiTester $I): void
    {
        $I->haveHttpHeader('Idempotency-Key', $this->newIdempotencyKey());
        $this->sendJsonPost($I, '/report', ['url' => 'https://' . str_repeat('a', 4090) . '.test']);
        $I->seeResponseCodeIs(413);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'type'   => '/problems/http-413',
            'status' => 413,
            'detail' => 'Request body must not exceed 4096 bytes.',
        ]);
        $I->deleteHeader('Idempotency-Key');
    }

    public function createReportRejectsUrlLongerThanLimit(ApiTester $I): void
    {
        $I->haveHttpHeader('Idempotency-Key', $this->newIdempotencyKey());
        $this->sendJsonPost($I, '/report', ['url' => 'https://' . str_repeat('a', 20) . '.test']);
        $I->seeResponseCodeIs(422);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'type'   => '/problems/validation-failed',
            'status' => 422,
        ]);
        $I->deleteHeader('Idempotency-Key');
    }

    public function createReport(ApiTester $I): void
    {
        $idempotencyKey = $this->newIdempotencyKey();
        $websiteUrl = $this->uniqueWebsiteUrl();

        $I->haveHttpHeader('Idempotency-Key', $idempotencyKey);
        $this->sendJsonPost($I, '/report', ['url' => $websiteUrl]);
        $I->seeResponseCodeIs(202);
        $I->seeResponseIsJson();
        $I->seeResponseJsonMatchesJsonPath('$.data.uuid');
        $I->seeResponseJsonMatchesJsonPath('$.data.status');
        $I->seeResponseJsonMatchesJsonPath('$.data.progress');

        $reportUuid = $I->grabDataFromResponseByJsonPath('$.data.uuid')[0] ?? null;

        if (!is_string($reportUuid)) {
            throw new RuntimeException('Expected report UUID in response.');
        }

        $I->seeHttpHeader('Location', '/report/' . $reportUuid);

        $I->haveHttpHeader('Idempotency-Key', $idempotencyKey);
        $this->sendJsonPost($I, '/report', ['url' => $websiteUrl]);
        $I->seeResponseCodeIs(202);
        $I->seeResponseIsJson();

        $retryReportUuid = $I->grabDataFromResponseByJsonPath('$.data.uuid')[0];
        if ($reportUuid !== $retryReportUuid) {
            throw new RuntimeException('Idempotent retry returned a different report UUID.');
        }

        $I->deleteHeader('Idempotency-Key');
    }

    public function createReportRejectsReusedIdempotencyKeyForDifferentUrl(ApiTester $I): void
    {
        $idempotencyKey = $this->newIdempotencyKey();

        $I->haveHttpHeader('Idempotency-Key', $idempotencyKey);
        $this->sendJsonPost($I, '/report', ['url' => $this->uniqueWebsiteUrl()]);
        $I->seeResponseCodeIs(202);

        $I->haveHttpHeader('Idempotency-Key', $idempotencyKey);
        $this->sendJsonPost($I, '/report', ['url' => $this->uniqueWebsiteUrl()]);
        $I->seeResponseCodeIs(409);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'type'   => '/problems/http-409',
            'status' => 409,
            'detail' => 'Idempotency-Key was already used for a different report request.',
        ]);

        $I->deleteHeader('Idempotency-Key');
    }

    public function paginateReports(ApiTester $I): void
    {
        $websiteUuid = $this->createReportAndGrabWebsiteUuid($I);

        $I->sendGet(sprintf('/report/paginate/%s/1/10', $websiteUuid));
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseIsJson();
        $I->seeResponseJsonMatchesJsonPath('$.data');
        $I->seeResponseJsonMatchesJsonPath('$.page');
        $I->seeResponseJsonMatchesJsonPath('$.totalPages');
    }

    public function paginateWebsites(ApiTester $I): void
    {
        $I->sendGet('/web/paginate/1/10');
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseIsJson();
    }

    public function getWebsite(ApiTester $I): void
    {
        $websiteUuid = $this->createReportAndGrabWebsiteUuid($I);

        $I->sendGet('/web/' . $websiteUuid);
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseIsJson();
        $I->seeResponseJsonMatchesJsonPath('$.data.uuid');
        $I->seeResponseJsonMatchesJsonPath('$.data.reportCount');
    }

    private function createReportAndGrabWebsiteUuid(ApiTester $I): string
    {
        $I->haveHttpHeader('Idempotency-Key', $this->newIdempotencyKey());
        $this->sendJsonPost($I, '/report', ['url' => $this->uniqueWebsiteUrl()]);
        $I->seeResponseCodeIs(202);
        $I->deleteHeader('Idempotency-Key');

        $I->sendGet('/web/paginate/1/1');
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseIsJson();
        $I->seeResponseJsonMatchesJsonPath('$.data[0].uuid');

        $websiteUuid = $I->grabDataFromResponseByJsonPath('$.data[0].uuid')[0] ?? null;

        if (!is_string($websiteUuid)) {
            throw new RuntimeException('Expected website UUID in response.');
        }

        return $websiteUuid;
    }

    private function uniqueWebsiteUrl(): string
    {
        $token = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 16);

        return sprintf('https://%s.test', $token);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sendJsonPost(ApiTester $I, string $uri, array $payload): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost($uri, $payload);
        $I->deleteHeader('Content-Type');
    }

    private function newIdempotencyKey(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
