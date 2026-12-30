<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Controller;

use MulerTech\PasskeyBundle\Entity\WebauthnCredential;
use MulerTech\PasskeyBundle\Repository\WebauthnCredentialRepository;
use MulerTech\PasskeyBundle\Security\PasskeyUserInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Webauthn\Bundle\Repository\PublicKeyCredentialUserEntityRepositoryInterface;

/**
 * A user's passkeys: list them, delete one.
 *
 * The four ceremony endpoints are not here: `web-auth/webauthn-symfony-bundle` serves them
 * itself, and their paths are declared in the application's own configuration.
 */
#[IsGranted('ROLE_USER')]
final class PasskeyController extends AbstractController
{
    public function __construct(
        private readonly PublicKeyCredentialUserEntityRepositoryInterface $userEntities,
        private readonly WebauthnCredentialRepository $credentials,
        private readonly TranslatorInterface $translator,
        private readonly string $template,
        private readonly string $registerOptionsUrl,
        private readonly string $registerUrl,
    ) {
    }

    public function index(#[CurrentUser] PasskeyUserInterface $user): Response
    {
        $userEntity = $this->userEntities->findOneByUsername($user->getUserIdentifier());

        return $this->render($this->template, [
            'credentials' => null !== $userEntity ? $this->credentials->findAllForUserEntity($userEntity) : [],
            // The ceremony paths belong to the application, and the page has no business guessing
            // them: a wrong one answers 404 at the click, long after this page was rendered.
            'register_options_url' => $this->registerOptionsUrl,
            'register_url' => $this->registerUrl,
        ]);
    }

    public function delete(
        Request $request,
        WebauthnCredential $credential,
        #[CurrentUser] PasskeyUserInterface $user,
    ): Response {
        if ($this->accepts($request, 'delete-passkey', $credential, $user)) {
            $this->credentials->remove($credential);
            $this->flash('success', 'passkey.flash.deleted');
        }

        return $this->redirectToRoute('mulertech_passkey_index');
    }

    public function rename(
        Request $request,
        WebauthnCredential $credential,
        #[CurrentUser] PasskeyUserInterface $user,
    ): Response {
        if ($this->accepts($request, 'rename-passkey', $credential, $user)) {
            $label = trim($request->request->getString('label'));

            if ('' === $label) {
                $this->flash('error', 'passkey.flash.label_required');
            } else {
                $this->credentials->rename($credential, $label);
                $this->flash('success', 'passkey.flash.renamed');
            }
        }

        return $this->redirectToRoute('mulertech_passkey_index');
    }

    /**
     * Two conditions, never one: the token proves intent, the handle proves ownership. Without the
     * second, any signed-in user would reach someone else's key by guessing an id.
     */
    private function accepts(
        Request $request,
        string $intention,
        WebauthnCredential $credential,
        PasskeyUserInterface $user,
    ): bool {
        if ($credential->userHandle !== $user->getWebauthnUserHandle()) {
            throw $this->createNotFoundException('This passkey does not belong to the current user.');
        }

        if ($this->isCsrfTokenValid($intention.$credential->getId(), $request->request->getString('_token'))) {
            return true;
        }

        $this->flash('error', 'passkey.flash.expired');

        return false;
    }

    /**
     * Translated here rather than left as a key: an application displays its messages as it sees
     * fit, often without `|trans` and never with the domain of this bundle.
     */
    private function flash(string $type, string $key): void
    {
        $this->addFlash($type, $this->translator->trans($key, [], 'MulerTechPasskeyBundle'));
    }
}
