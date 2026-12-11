<?php

namespace Playbloom\Webhook;

use Symfony\Component\HttpFoundation\Request;

class GiteaWebhook extends GithubWebhook
{
    protected function validate(Request $request): void
    {
        if (empty($this->secret)) {
            return;
        }

        // hash_equals() takes as long for every wrong value and compares no numbers
        if ($request->headers->has('X-Gitea-Signature')) {
            $signature = hash_hmac('sha256', trim($request->getContent()), $this->secret);
            if (!hash_equals($signature, (string) $request->headers->get('X-Gitea-Signature'))) {
                throw new \InvalidArgumentException('Invalid Gitea Signature');
            }

            return;
        }

        // without a signature, the payload carries the secret, which may be of any JSON type
        $secret = json_decode($request->getContent())->secret ?? null;
        if (!is_string($secret) || !hash_equals($this->secret, $secret)) {
            throw new \InvalidArgumentException('Invalid Gitea Signature');
        }
    }
}
