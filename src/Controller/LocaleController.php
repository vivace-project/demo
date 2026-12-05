<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Controller;

use App\EventListener\LocaleListener;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The language switch in the header: keeps the language in the session (LocaleListener applies it) and goes back to
 * the page the user came from.
 */
final class LocaleController extends AbstractController
{
    #[Route('/locale/{locale}', name: 'app_locale', requirements: ['locale' => 'en|de'], methods: ['GET'])]
    public function switch(Request $request, string $locale): RedirectResponse
    {
        $request->getSession()->set(LocaleListener::SESSION_KEY, $locale);

        // only back to a page of the demo, never to another site the referrer may name
        $referer = (string) $request->headers->get('referer');
        if (str_starts_with($referer, $request->getSchemeAndHttpHost() . '/')) {
            return new RedirectResponse($referer);
        }

        return $this->redirectToRoute('vivace_admin_dashboard');
    }
}
