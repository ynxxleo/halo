<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class UtilityPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
    }

    private function document(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $this->assertTrue($document->loadHTML('<?xml encoding="UTF-8">'.$html));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }

    private function form(DOMXPath $document, string $action): DOMElement
    {
        $matches = $document->query('//form[@action="'.$action.'"]');
        $this->assertCount(1, $matches, 'The expected form action must be available exactly once.');
        $form = $matches->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $this->assertCount(1, $document->query('.//input[@name="_token" and @type="hidden" and string-length(@value) > 0]', $form));

        return $form;
    }

    private function assertCodeInput(DOMXPath $document, DOMElement $form): void
    {
        $inputs = $document->query('.//input[@name="code"]', $form);
        $this->assertCount(1, $inputs);
        $input = $inputs->item(0);
        $this->assertInstanceOf(DOMElement::class, $input);
        $this->assertSame('text', $input->getAttribute('type'));
        $this->assertSame('numeric', $input->getAttribute('inputmode'));
        $this->assertSame('one-time-code', $input->getAttribute('autocomplete'));
        $this->assertSame('[0-9]{6}', $input->getAttribute('pattern'));
        $this->assertSame('6', $input->getAttribute('maxlength'));
        $this->assertTrue($input->hasAttribute('required'));
        $this->assertSame('', $input->getAttribute('value'), 'A previous one-time code must not be rendered back into the page.');
        $this->assertNotSame('', $input->getAttribute('id'));
        $this->assertCount(1, $document->query('.//label[@for="'.$input->getAttribute('id').'"]', $form));
    }

    private function errors(string $field, string $message): ViewErrorBag
    {
        return (new ViewErrorBag())->put('default', new MessageBag([$field => [$message]]));
    }

    public function test_verification_pages_require_a_pending_login_session(): void
    {
        $this->get(route('login.otp'))->assertForbidden();
        $this->get(route('login.whatsapp.verify'))->assertForbidden();
    }

    public function test_email_verification_escapes_feedback_and_keeps_verify_and_resend_separate(): void
    {
        $recipient = '<script>recipient@example.test</script>';
        $status = 'Another code was sent <securely>.';
        $error = 'That code is invalid <try again>.';
        $response = $this->withSession([
            'login_otp_user' => 101,
            'login_otp_email' => $recipient,
            'login_otp_signup' => false,
            'status' => $status,
            'errors' => $this->errors('code', $error),
            '_old_input' => ['code' => '123456'],
        ])->get(route('login.otp'));

        $response->assertOk()
            ->assertSee($recipient)
            ->assertSee($status)
            ->assertSee($error)
            ->assertDontSee($recipient, false)
            ->assertDontSee($status, false)
            ->assertDontSee($error, false);
        $document = $this->document($response->getContent());
        $verify = $this->form($document, route('login.otp.verify'));
        $resend = $this->form($document, route('login.otp.resend'));
        $this->assertNotSame($verify, $resend);
        $this->assertCodeInput($document, $verify);
        $this->assertCount(0, $document->query('.//input[@name="code"]', $resend));
        $this->assertCount(1, $document->query('//*[@role="status" and contains(., "Another code was sent")]'));
        $this->assertCount(1, $document->query('//*[@role="alert" and contains(., "That code is invalid")]'));
        $this->assertGreaterThanOrEqual(1, $document->query('//a[@href="'.route('login').'"]')->length);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_signup_verification_identifies_the_new_account_and_recipient(): void
    {
        $response = $this->withSession([
            'login_otp_user' => 102,
            'login_otp_email' => 'new-creator@example.test',
            'login_otp_signup' => true,
        ])->get(route('login.otp'));

        $response->assertOk()->assertSee('Verify your new account.')->assertSee('new-creator@example.test');
        $document = $this->document($response->getContent());
        $this->assertCodeInput($document, $this->form($document, route('login.otp.verify')));
        $this->form($document, route('login.otp.resend'));
    }

    public function test_whatsapp_verification_uses_its_existing_form_and_code_request_link(): void
    {
        $response = $this->withSession([
            'whatsapp_login_user' => 103,
            'errors' => $this->errors('code', 'That WhatsApp code is invalid or expired.'),
            '_old_input' => ['code' => '654321'],
        ])->get(route('login.whatsapp.verify'));

        $response->assertOk()->assertSee('That WhatsApp code is invalid or expired.');
        $document = $this->document($response->getContent());
        $this->assertCodeInput($document, $this->form($document, route('login.whatsapp.verify.store')));
        $this->assertGreaterThanOrEqual(1, $document->query('//a[@href="'.route('login.whatsapp').'"]')->length);
        $this->assertCount(0, $document->query('//form[contains(@action, "resend")]'));
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_whatsapp_code_request_keeps_its_phone_form_and_validation_feedback(): void
    {
        $response = $this->withSession([
            'errors' => $this->errors('phone', 'No MyGee account is connected to that WhatsApp number.'),
            '_old_input' => ['phone' => '+234 801 234 5678'],
        ])->get(route('login.whatsapp'));

        $response->assertOk()->assertSee('No MyGee account is connected to that WhatsApp number.');
        $document = $this->document($response->getContent());
        $form = $this->form($document, route('login.whatsapp.send'));
        $inputs = $document->query('.//input[@name="phone"]', $form);
        $this->assertCount(1, $inputs);
        $input = $inputs->item(0);
        $this->assertInstanceOf(DOMElement::class, $input);
        $this->assertSame('tel', $input->getAttribute('type'));
        $this->assertSame('+234 801 234 5678', $input->getAttribute('value'));
        $this->assertSame('32', $input->getAttribute('maxlength'));
        $this->assertTrue($input->hasAttribute('required'));
        $this->assertNotSame('', $input->getAttribute('id'));
        $this->assertCount(1, $document->query('.//label[@for="'.$input->getAttribute('id').'"]', $form));
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_legal_documents_share_public_navigation_and_one_rendered_footer(): void
    {
        foreach (['terms' => 'Terms of Service', 'legal' => 'Legal', 'copyright' => 'Copyright'] as $route => $title) {
            $response = $this->get(route($route));
            $response->assertOk()->assertSee($title);
            $document = $this->document($response->getContent());
            $this->assertCount(1, $document->query('//body[contains(concat(" ", normalize-space(@class), " "), " mygee-public-workspace ")]'), $route);
            $this->assertCount(1, $document->query('//nav[@aria-label="Quick navigation"]'), $route);
            $this->assertCount(1, $document->query('//footer[@data-mygee-footer and not(ancestor::template)]'), $route);
            $this->assertGreaterThanOrEqual(1, $document->query('//a[@href="'.route('contact').'"]')->length, $route);
        }

        Mail::assertNothingSent();
        Http::assertNothingSent();
    }
}
