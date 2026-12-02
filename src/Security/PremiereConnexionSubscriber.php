<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsEventListener]
final class PremiereConnexionSubscriber
{
    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
        private readonly ?Profiler $profiler = null,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        if ($request->isMethod('POST') && in_array($route, ['admin_utilisateurs', 'admin_utilisateurs_reinitialiser', 'app_changer_mot_de_passe'], true)) {
            $this->profiler?->disable();
        }

        $compte = $this->security->getUser();
        if ($compte instanceof Utilisateur && $compte->doitChangerMotDePasse()
            && !in_array($route, ['app_changer_mot_de_passe', 'app_logout'], true)) {
            $event->setResponse(new RedirectResponse(
                $this->urls->generate('app_changer_mot_de_passe'),
                Response::HTTP_SEE_OTHER,
            ));
        }
    }
}
