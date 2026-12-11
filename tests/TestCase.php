<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // MAIL_MAILER=array di phpunit.xml ferma solo il mailer di default:
        // quelli che provano SMTP e sendmail (retry/failover) manderebbero
        // mail vere a ogni giro di test.
        foreach (array_keys(config('mail.mailers', [])) as $mailer) {
            if (in_array(config("mail.mailers.$mailer.transport"), ['failover', 'retry'], true)) {
                config(["mail.mailers.$mailer" => ['transport' => 'array']]);
            }
        }
    }
}
