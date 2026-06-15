<?php

namespace insign\BB;

use stdClass;
use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;

class Cobranca
{
  protected Client $httpClient;
  protected ?stdClass $token = null;
  protected int $tokenExpiresAt = 0;

  public function __construct(
    private string $clientID,
    private string $clientSecret,
    private string $developerKey,
    protected bool $production = FALSE
  )
  {
    $this->setHttpClient(new Client());

  }

  public function getUrlToken(): string
  {
    return "https://oauth." . ($this->isProduction() ? '' : 'sandbox.') . "bb.com.br/oauth/token";
  }

  public function getUrlApi(): string
  {
    return "https://api." . ($this->isProduction() ? '' : 'sandbox.') . "bb.com.br/";
  }

  // Reutiliza token em cache se ainda válido, evitando chamadas desnecessárias à API OAuth
  public function getTokenAccess()
  {
    if ($this->token && time() < $this->tokenExpiresAt) {
      return $this->token;
    }

    $headers = [
      "Content-Type"  => "application/x-www-form-urlencoded",
      "Authorization" => "Basic " . $this->getBasicHash(),
    ];

    $body = [
      'grant_type' => "client_credentials",
      'scope'      => "cobrancas.boletos-info cobrancas.boletos-requisicao",
    ];

    $response = $this->getHttpClient()->post(
      $this->getUrlToken(),
      [
        'headers'     => $headers,
        'form_params' => $body,
      ]
    );

    $this->token = $this->processAnswer($response);
    $this->tokenExpiresAt = time() + ($this->token->expires_in ?? 3600) - 60;

    return $this->token;
  }

  public function registrarBoleto(array $campos): stdClass
  {
    $response = $this->getHttpClient()->post(
      uri    : $this->getUrlApi() . "cobrancas/v2/boletos",
      options: [
                 "headers" => $this->getAuthHeaders(),
                 "json"    => $campos,
                 "query"   => ["gw-dev-app-key" => $this->developerKey],
               ]
    );

    return $this->processAnswer($response);
  }

  public function alterarBoleto($id, array $campos): stdClass
  {
    $response = $this->getHttpClient()->patch(
      $this->getUrlApi() . "cobrancas/v2/boletos/{$id}",
      [
        "headers" => $this->getAuthHeaders(),
        "json"    => $campos,
        "query"   => ["gw-dev-app-key" => $this->developerKey],
      ]
    );

    return $this->processAnswer($response);
  }

  public function verBoleto(int|string $id, int|string $convenio): stdClass
  {
    $response = $this->getHttpClient()->get(
      $this->getUrlApi() . "cobrancas/v2/boletos/{$id}",
      [
        "headers" => $this->getAuthHeaders(),
        "query"   => [
          "gw-dev-app-key" => $this->developerKey,
          "numeroConvenio"  => $convenio,
        ],
      ]
    );

    return $this->processAnswer($response);
  }

  public function listarBoletos(array $filtros): stdClass
  {
    $query = array_merge(["gw-dev-app-key" => $this->developerKey], $filtros);

    $response = $this->getHttpClient()->get(
      $this->getUrlApi() . "cobrancas/v2/boletos",
      [
        "headers" => $this->getAuthHeaders(),
        "query"   => $query,
      ]
    );

    return $this->processAnswer($response);
  }

  public function baixarBoleto(int|string $id, int|string $convenio): stdClass
  {
    $response = $this->getHttpClient()->post(
      $this->getUrlApi() . "cobrancas/v2/boletos/{$id}/baixar",
      [
        "headers" => $this->getAuthHeaders(),
        "json"    => ["numeroConvenio" => $convenio],
        "query"   => ["gw-dev-app-key" => $this->developerKey],
      ]
    );

    return $this->processAnswer($response);
  }

  public function setProduction(bool $production): void
  {
    $this->production = $production;
    $this->token = null;
    $this->tokenExpiresAt = 0;
  }

  public function isProduction(): bool
  {
    return $this->production;
  }

  public function getBasicHash(): string
  {
    return base64_encode("{$this->clientID}:{$this->clientSecret}");
  }

  public function getAuthHeaders(): array
  {
    return [
      "Authorization"               => "Bearer " . $this->getTokenAccess()->access_token,
      "Content-Type"                => "application/json",
      "X-Developer-Application-Key" => $this->developerKey,
    ];
  }

  public function processAnswer(ResponseInterface $response): stdClass
  {
    return json_decode($response->getBody()->getContents(), FALSE, 512, JSON_THROW_ON_ERROR);
  }

  public function getHttpClient(): Client
  {
    return $this->httpClient;
  }

  public function setHttpClient(Client $httpClient): void
  {
    $this->httpClient = $httpClient;
  }

}
