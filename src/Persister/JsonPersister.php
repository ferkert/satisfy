<?php

namespace Ferkert\Persister;

use Ferkert\Model\Configuration;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerAwareTrait;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Json definition file persister
 *
 * @author Ludovic Fleury <ludo.fleury@gmail.com>
 *
 * @implements PersisterInterface<Configuration>
 */
class JsonPersister implements PersisterInterface
{
    use SerializerAwareTrait;

    /**
     * @param PersisterInterface<string> $persister
     */
    public function __construct(
        private PersisterInterface $persister,
        SerializerInterface $serializer,
        private string $satisClass,
    ) {
        $this->setSerializer($serializer);
    }

    public function load(): Configuration
    {
        $jsonString = $this->persister->load();
        if ('' === trim($jsonString)) {
            throw new \RuntimeException('Satis file is empty.');
        }

        return $this->serializer->deserialize($jsonString, $this->satisClass, 'json');
    }

    /**
     * @param Configuration $object
     */
    public function flush($object): void
    {
        $jsonString = $this->serializer->serialize($object, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => JSON_PRETTY_PRINT,
        ]);
        $this->persister->flush($jsonString);
    }
}
