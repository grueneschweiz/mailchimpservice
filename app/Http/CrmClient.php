<?php


namespace App\Http;


use App\OAuthClient;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

class CrmClient
{
    private $clientId;
    private $clientSecret;
    private $token;
    private $guzzle;

    /**
     * Wait times in seconds before each retry of a request that failed with a
     * transient server or network error. Empty: never retry.
     *
     * @var int[]
     */
    private $retryDelays = [];

    /**
     * @var callable|null receives the log message of each retry
     */
    private $retryLogger;

    /**
     * CrmClient constructor
     *
     * @param int $clientId the oAuth2 client credentials id
     * @param string $clientSecret the oAuth2 client credentials secret
     * @param string $apiUrl the base url of the api
     * @param int[] $retryDelays seconds to wait before each retry after a
     *                           transient error (5xx, network). Keep it short:
     *                           an overloaded server must not be hammered.
     *                           Only use it for clients that do safe requests,
     *                           see {@see self::shouldRetry()}.
     * @param callable|null $retryLogger function(string $message) to log retries
     */
    public function __construct(
        int $clientId,
        string $clientSecret,
        string $apiUrl,
        array $retryDelays = [],
        ?callable $retryLogger = null
    )
    {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->retryDelays = array_values($retryDelays);
        $this->retryLogger = $retryLogger;
        $this->guzzle = new Client([
            'base_uri' => $this->forceSSL($apiUrl),
            'handler' => $this->createHandlerStack(),
        ]);

        $this->loadToken();
    }

    /**
     * Guzzle's default handler stack, plus a retry middleware if retry delays
     * are given.
     *
     * @param callable|null $handler the HTTP handler (tests pass a mock)
     *
     * @return HandlerStack
     */
    private function createHandlerStack(?callable $handler = null): HandlerStack
    {
        $stack = HandlerStack::create($handler);

        if ($this->retryDelays) {
            $stack->push(Middleware::retry(
                fn(...$args) => $this->shouldRetry(...$args),
                fn(int $retries) => $this->retryDelays[$retries - 1] * 1000
            ), 'retry_transient_errors');
        }

        return $stack;
    }

    /**
     * Decide if a failed request is retried: only after a network error or a
     * 500, 502, 503 or 504, at most once per retry delay. Never 4xx.
     *
     * POST requests are not retried (except the read only member/match), as
     * the server might have written the data before failing.
     *
     * @param int $retries number of retries done so far
     * @param RequestInterface $request
     * @param ResponseInterface|null $response
     * @param \Throwable|null $exception
     *
     * @return bool
     */
    private function shouldRetry(
        int $retries,
        RequestInterface $request,
        ?ResponseInterface $response = null,
        ?\Throwable $exception = null
    ): bool
    {
        if ($retries >= count($this->retryDelays)) {
            return false;
        }

        if ('POST' === $request->getMethod()
            && !str_ends_with(rtrim($request->getUri()->getPath(), '/'), 'member/match')) {
            return false;
        }

        if ($response) {
            $reason = 'status ' . $response->getStatusCode();
            $transient = in_array($response->getStatusCode(), [500, 502, 503, 504], true);
        } else {
            $reason = $exception ? $exception->getMessage() : 'unknown error';
            $transient = $exception instanceof TransferException;
        }

        if (!$transient) {
            return false;
        }

        $delay = $this->retryDelays[$retries];
        $max = count($this->retryDelays);
        $message = sprintf(
            'CRM request %s %s failed (%s). Retrying in %ds (retry %d of %d).',
            $request->getMethod(),
            $request->getUri()->getPath(),
            $reason,
            $delay,
            $retries + 1,
            $max
        );

        if ($this->retryLogger) {
            ($this->retryLogger)($message);
        } else {
            Log::warning($message);
        }

        return true;
    }

    /**
     * Make sure the given url is always using httpS
     *
     * @param string $url
     *
     * @return string
     */
    private function forceSSL(string $url)
    {
        $url = preg_replace('/^\/\//', 'https://', $url);
        $url = preg_replace('/^http:\/\//', 'https://', $url);

        return $url;
    }

    /**
     * Get the oauth token of this client
     */
    private function loadToken()
    {
        $client = OAuthClient::find($this->clientId);

        if (!$client) {
            $client = $this->addClient();
        }

        $this->token = $client->token;

        if (!$this->isTokenValid()) {
            $this->refreshToken($client);
        }
    }

    /**
     * Add new client
     *
     * @return OAuthClient
     */
    private function addClient(): OAuthClient
    {
        $client = new OAuthClient();

        $client->client_id = $this->clientId;
        $client->client_secret = $this->clientSecret;
        $client->save();

        return $client;
    }

    /**
     * Test the current token against the api to chekc if it is (still) valid
     *
     * @return bool
     *
     * @throws GuzzleException
     */
    private function isTokenValid(): bool
    {
        try {
            $this->get('/api/v1/auth');

            return true;
        } catch (ClientException $e) {
            return false;
        }
    }

    /**
     * Get
     *
     * @param string $relativeUrl
     *
     * @return ResponseInterface
     *
     * @throws GuzzleException
     */
    public function get(string $relativeUrl)
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];

        return $this->guzzle->get($relativeUrl, ['headers' => $headers]);
    }

    /**
     * Get a fresh access token
     *
     * @param OAuthClient $client
     *
     * @throws GuzzleException
     */
    private function refreshToken(OAuthClient $client)
    {
        $res = $this->guzzle->post(
            '/oauth/token',
            [
                'form_params' => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'scope' => '',
                ]
            ]
        );

        $body = json_decode((string)$res->getBody());
        $this->token = $body->access_token;

        $client->token = $this->token;
        $client->save();
    }

    /**
     * Upsert
     *
     * @param string $relativeUrl
     * @param array $data
     *
     * @return ResponseInterface
     *
     * @throws GuzzleException
     */
    public function post(string $relativeUrl, array $data)
    {
        return $this->guzzle->post($relativeUrl, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->token,
                'Accept' => 'application/json',
            ],
            'json' => $data,
            'allow_redirects' => false,
        ]);
    }

    /**
     * Update
     *
     * @param string $relativeUrl
     * @param array $data
     *
     * @return ResponseInterface
     *
     * @throws GuzzleException
     */
    public function put(string $relativeUrl, array $data)
    {
        return $this->guzzle->put($relativeUrl, [
            'headers' => ['Authorization' => 'Bearer ' . $this->token],
            'body' => json_encode($data)
        ]);
    }
}
