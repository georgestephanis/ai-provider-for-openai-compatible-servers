<?php

/**
 * OpenAI Compatible Servers embedding generation model class.
 *
 * @since 1.1.0
 *
 * @package WordPress\OpenAiCompatibleServersProvider
 */

declare(strict_types=1);

namespace WordPress\OpenAiCompatibleServersProvider\Models;

if (!defined('ABSPATH')) {
    exit;
}

use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;
use WordPress\AiClient\Results\DTO\EmbeddingResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\OpenAiCompatibleServersProvider\Provider\OpenAiCompatibleServersProvider;

/**
 * Class for an OpenAI Compatible Servers embedding generation model.
 *
 * Only load this on an AI Client that has EmbeddingGenerationModelInterface.
 *
 * @since 1.1.0
 */
class OpenAiCompatibleServersEmbeddingGenerationModel extends AbstractApiBasedModel implements
    EmbeddingGenerationModelInterface
{
    use ConfiguredHeadersTrait;

    /**
     * {@inheritDoc}
     *
     * @since 1.1.0
     */
    public function generateEmbeddingResult(array $inputs): EmbeddingResult
    {
        $texts = [];
        foreach ($inputs as $input) {
            $text = $input->getText();
            if (null === $text) {
                throw new InvalidArgumentException('Embedding inputs must be text.');
            }
            $texts[] = $text;
        }

        $data = [
            'model' => $this->metadata()->getId(),
            'input' => $texts,
        ];
        // Only sent when asked for: many servers reject it for models with a fixed size.
        $dimensions = $this->getConfig()->getDimensions();
        if (null !== $dimensions) {
            $data['dimensions'] = $dimensions;
        }

        $options = $this->getRequestOptions();
        if (null === $options) {
            $options = new RequestOptions();
            $options->setTimeout(120.0);
        }

        $method = HttpMethodEnum::POST();
        $request = new Request(
            $method,
            OpenAiCompatibleServersProvider::url('embeddings'),
            $this->withConfiguredHeaders(['Content-Type' => 'application/json'], 'embeddings', $method->value),
            $data,
            $options
        );
        $request = $this->getRequestAuthentication()->authenticateRequest($request);
        $response = $this->getHttpTransporter()->send($request);
        ResponseUtil::throwIfNotSuccessful($response);

        $body = $response->getData();
        if (!isset($body['data']) || !is_array($body['data'])) {
            throw ResponseException::fromMissingData('OpenAI Compatible', 'data');
        }

        // `index` says which input a vector belongs to; don't rely on the order they come back in.
        $vectors = [];
        foreach (array_values($body['data']) as $position => $item) {
            if (!is_array($item) || empty($item['embedding']) || !is_array($item['embedding'])) {
                throw ResponseException::fromMissingData('OpenAI Compatible', 'data[].embedding');
            }
            $vectors[(int) ($item['index'] ?? $position)] = array_map('floatval', array_values($item['embedding']));
        }
        ksort($vectors);
        if (array_keys($vectors) !== array_keys($texts)) {
            throw ResponseException::fromInvalidData(
                'OpenAI Compatible',
                'data',
                'Expected exactly one embedding for each input.'
            );
        }

        $usage = isset($body['usage']) && is_array($body['usage']) ? $body['usage'] : [];
        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);

        return new EmbeddingResult(
            isset($body['id']) && is_string($body['id']) ? $body['id'] : '',
            $vectors,
            count($vectors[0]),
            new TokenUsage($promptTokens, 0, (int) ($usage['total_tokens'] ?? $promptTokens)),
            $this->providerMetadata(),
            $this->metadata()
        );
    }
}
