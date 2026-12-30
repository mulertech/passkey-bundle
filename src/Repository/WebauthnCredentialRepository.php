<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use MulerTech\PasskeyBundle\Entity\WebauthnCredential;
use Symfony\Component\HttpFoundation\RequestStack;
use Webauthn\Bundle\Repository\CanSaveCredentialRecord;
use Webauthn\Bundle\Repository\CredentialRecordRepositoryInterface;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * @extends ServiceEntityRepository<WebauthnCredential>
 */
class WebauthnCredentialRepository extends ServiceEntityRepository implements CredentialRecordRepositoryInterface, CanSaveCredentialRecord
{
    public function __construct(ManagerRegistry $registry, private readonly ?RequestStack $requests = null)
    {
        parent::__construct($registry, WebauthnCredential::class);
    }

    public function findOneByCredentialId(string $publicKeyCredentialId): ?CredentialRecord
    {
        /** @var WebauthnCredential|null $credential */
        $credential = $this->createQueryBuilder('c')
            ->where('c.publicKeyCredentialId = :id')
            // The column uses the "base64" Doctrine type: the raw binary id has to be encoded
            // to match what is stored.
            ->setParameter('id', base64_encode($publicKeyCredentialId))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $credential;
    }

    /**
     * @return list<WebauthnCredential>
     */
    public function findAllForUserEntity(PublicKeyCredentialUserEntity $publicKeyCredentialUserEntity): array
    {
        /** @var list<WebauthnCredential> $credentials */
        $credentials = $this->createQueryBuilder('c')
            ->where('c.userHandle = :userHandle')
            ->setParameter('userHandle', $publicKeyCredentialUserEntity->id)
            ->orderBy('c.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $credentials;
    }

    public function saveCredentialRecord(CredentialRecord $credentialRecord): void
    {
        if (!$credentialRecord instanceof WebauthnCredential) {
            $credentialRecord = WebauthnCredential::fromRecord($credentialRecord, $this->requestedLabel());
        }

        $this->getEntityManager()->persist($credentialRecord);
        $this->getEntityManager()->flush();
    }

    public function rename(WebauthnCredential $credential, string $label): void
    {
        $credential->setLabel($label);
        $this->getEntityManager()->flush();
    }

    public function remove(WebauthnCredential $credential): void
    {
        $this->getEntityManager()->remove($credential);
        $this->getEntityManager()->flush();
    }

    /**
     * The ceremony belongs to web-auth, which hands over the record alone: the name typed by the
     * user travels in the query string of the registration request.
     */
    private function requestedLabel(): string
    {
        $label = trim($this->requests?->getCurrentRequest()?->query->getString('label') ?? '');

        return '' !== $label ? $label : 'Passkey';
    }
}
