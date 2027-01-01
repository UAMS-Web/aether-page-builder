<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Fields\Value;
use UAMSWeb\Aether\PageBuilder\Modifiers\LinkContactDetails;

/**
 * Which email addresses and phone numbers in plain text become links (UAMS-Web/aether-page-builder#269).
 *
 * @command  vendor/bin/pest tests/Integration/LinkContactDetailsTest.php
 */
beforeEach(function (): void {
    // A site finds the modifier by its folder, and a test has to register it
    LinkContactDetails::register();
});

/**
 * Run the modifier on a value.
 *
 * @param  mixed  $value  The value to run it on.
 * @return string What it returns.
 */
function linkContactDetails(mixed $value): string
{
    return (new LinkContactDetails)->index($value, [], []);
}

it('links an email address and leaves the punctuation around it outside', function (string $text, string $expected): void {
    expect(linkContactDetails($text))->toBe($expected);
})->with(function (): array {
    $link = '<a class="contact-link" href="mailto:info@uams.edu">info@uams.edu</a>';

    return [
        'alone' => ['info@uams.edu', $link],
        'period' => ['Write to info@uams.edu.', "Write to {$link}."],
        'comma' => ['Write to info@uams.edu, please', "Write to {$link}, please"],
        'parentheses' => ['Us (info@uams.edu)', "Us ({$link})"],
        'angle brackets' => ['Us <info@uams.edu>', "Us &lt;{$link}&gt;"],
        'quotation marks' => ["'info@uams.edu'", "&#039;{$link}&#039;"],
        'question mark' => ['Is it info@uams.edu?', "Is it {$link}?"],
        'hyphen' => ['info@uams.edu- write', "{$link}- write"],
        'two of them' => ['info@uams.edu/info@uams.edu', "{$link}/{$link}"],
        'non-breaking space before' => ['or&nbsp;info@uams.edu', "or&nbsp;{$link}"],
        'subdomain and plus' => ['a.b+c_d@mail.uams.edu', '<a class="contact-link" href="mailto:a.b+c_d@mail.uams.edu">a.b+c_d@mail.uams.edu</a>'],
        'apostrophe' => ["o'brien@uams.edu", '<a class="contact-link" href="mailto:o%27brien@uams.edu">o&#039;brien@uams.edu</a>'],
        'ampersand' => ['r&d@uams.edu', '<a class="contact-link" href="mailto:r%26d@uams.edu">r&amp;d@uams.edu</a>'],
        'percent sign' => ['a%b@uams.edu', '<a class="contact-link" href="mailto:a%25b@uams.edu">a%b@uams.edu</a>'],
    ];
});

it('links no text that only resembles an email address', function (string $text): void {
    expect(linkContactDetails($text))->toBe($text);
})->with([
    'handle' => ['Follow @uams'],
    'no domain ending' => ['info@uams'],
    'two at signs' => ['info@uams.edu@example'],
    'digit after' => ['info@uams.edu1'],
    'accented letter before the at sign' => ['josé@uams.edu'],
    'inside a web address' => ['https://example.com/info@uams.edu'],
    'inside a www address' => ['www.example.com/info@uams.edu'],
]);

it('links a US phone number, showing it as typed', function (string $typed, string $href): void {
    expect(linkContactDetails("Call {$typed}."))->toBe('Call <a class="contact-link" href="'.$href.'">'.$typed.'</a>.');
})->with([
    'hyphens' => ['501-686-6080', 'tel:+15016866080'],
    'parentheses' => ['(501) 686-6080', 'tel:+15016866080'],
    'parentheses, no space' => ['(501)686-6080', 'tel:+15016866080'],
    'parentheses, non-breaking space' => ['(501)&nbsp;686-6080', 'tel:+15016866080'],
    'periods' => ['501.686.6080', 'tel:+15016866080'],
    'country code' => ['1-800-942-8267', 'tel:+18009428267'],
    'country code with a plus sign' => ['+1 501-686-6080', 'tel:+15016866080'],
    'comma and ext.' => ['501-686-6080, ext. 123', 'tel:+15016866080;ext=123'],
    'ext. with non-breaking space' => ['501-686-6080, ext.&nbsp;123', 'tel:+15016866080;ext=123'],
    'extension' => ['(501) 686-6080 extension 4', 'tel:+15016866080;ext=4'],
    'x' => ['501.686.6080 x12345', 'tel:+15016866080;ext=12345'],
]);

it('links each of several numbers', function (): void {
    expect(linkContactDetails('501-686-6080/501-686-6081 (501-686-6082)'))->toBe(
        '<a class="contact-link" href="tel:+15016866080">501-686-6080</a>/'
        .'<a class="contact-link" href="tel:+15016866081">501-686-6081</a> ('
        .'<a class="contact-link" href="tel:+15016866082">501-686-6082</a>)'
    );
});

it('links no number that is not a phone number', function (string $text): void {
    expect(linkContactDetails($text))->toBe($text);
})->with([
    'year' => ['Since 1879'],
    'years' => ['2026-2027'],
    'date' => ['2027-01-01'],
    'date with periods' => ['01.01.2027'],
    'amount' => ['$1,500,000.00'],
    'amount in the shape of a number' => ['$501.686.6080'],
    'ZIP code' => ['Little Rock, AR 72205-7199'],
    'grant number' => ['R01-CA-123456'],
    'trial number' => ['NCT01234567'],
    'ten digits' => ['5016866080'],
    'ID with a number sign' => ['#501-686-6080'],
    'ID with a letter prefix' => ['A-501-686-6080'],
    'longer number' => ['978-501-686-6080'],
    'longer number after' => ['501-686-6080-12'],
    'fourth part after a period' => ['501.686.6080.1'],
    'digit after' => ['501-686-60801'],
    'letter after' => ['501-686-6080b'],
    'Social Security number' => ['501-68-6080'],
    'area code that does not exist' => ['101-686-6080'],
    'exchange that does not exist' => ['501-086-6080'],
    'mixed separators' => ['501-686.6080'],
    'inside a web address' => ['https://example.com/501-686-6080'],
]);

it('links no fax number', function (string $text): void {
    expect(linkContactDetails($text))->toBe($text);
})->with([
    'label' => ['Fax: 501-686-6080'],
    'lowercase label' => ['fax 501-686-6080'],
    'label with more words' => ['Fax number is (501) 686-6080'],
    'facsimile' => ['Facsimile: 501-686-6080'],
    'eFax' => ['eFax 501-686-6080'],
    'non-breaking space' => ['Fax:&nbsp;501-686-6080'],
    'abbreviation' => ['Fax No. 501-686-6080'],
    'verb' => ['Fax the form to our clinic at 501-686-6080'],
    'after' => ['501-686-6080 fax'],
    'after in parentheses' => ['501-686-6080 (fax)'],
    'after a comma' => ['501-686-6080, fax'],
    'after an extension' => ['501-686-6080, ext. 12 (fax only)'],
]);

it('links the phone number beside a fax number', function (string $text, string $phone, string $fax): void {
    $out = linkContactDetails($text);

    expect($out)->toContain('">'.$phone.'</a>')->toContain($fax)->not->toContain('">'.$fax)
        ->and(substr_count($out, '<a '))->toBe(1);
})->with([
    'labels before' => ['Phone: 501-686-6080 Fax: 501-686-6081', '501-686-6080', '501-686-6081'],
    'fax first' => ['Fax: 501-686-6081, phone: 501-686-6080', '501-686-6080', '501-686-6081'],
    'one label' => ['501-686-6080, fax 501-686-6081', '501-686-6080', '501-686-6081'],
    'labels after' => ['501-686-6081 fax, 501-686-6080 phone', '501-686-6080', '501-686-6081'],
    'labels in parentheses' => ['501-686-6081 (fax) 501-686-6080 (phone)', '501-686-6080', '501-686-6081'],
    'an earlier sentence' => ['Fax: 501-686-6081. Questions? 501-686-6080', '501-686-6080', '501-686-6081'],
]);

it('links a number when a fax is only mentioned', function (string $text): void {
    expect(linkContactDetails($text))->toContain('<a class="contact-link" href="tel:+15016866080">');
})->with([
    'an earlier sentence' => ['We have no fax. Our number is 501-686-6080'],
    'a nearer label' => ['To send a fax, call 501-686-6080'],
    'a longer word' => ['Halifax office 501-686-6080'],
    'a later sentence' => ['501-686-6080. Fax is not accepted'],
    'a later word' => ['501-686-6080, or write, or fax'],
]);

it('escapes typed HTML and adds no markup but its links', function (): void {
    $out = linkContactDetails('<b onclick="x">Fish & chips</b> &amp; <a href="tel:501-686-6080">501-686-6080</a>');

    // Take the links out again: what is left is the text as `sanitize` prints it
    $left = preg_replace('/<a class="contact-link" href="tel:\+15016866080">(.*?)<\/a>/', '$1', $out);

    expect($left)->toBe('&lt;b onclick=&quot;x&quot;&gt;Fish &amp; chips&lt;/b&gt; &amp; &lt;a href=&quot;tel:501-686-6080&quot;&gt;501-686-6080&lt;/a&gt;')
        ->and(substr_count($out, '<a class="contact-link"'))->toBe(2);
});

it('prints text with nothing to link exactly as `sanitize` and `widont` do', function (string $text): void {
    $before = (string) Antlers::parse('{{ text | sanitize | widont }}', ['text' => $text], true);

    expect((string) Antlers::parse('{{ text | sanitize | widont | link_contact_details }}', ['text' => $text], true))->toBe($before);
})->with([
    'plain' => ['One two three'],
    'entities' => ["Fish & chips, 'a' \"b\" &copy;"],
    'lines' => ["One two\nthree four\n"],
    'empty' => [''],
]);

it('keeps the last words together and the link whole after `widont`', function (string $text, string $expected): void {
    expect((string) Antlers::parse('{{ text | sanitize | widont | link_contact_details }}', ['text' => $text], true))->toBe($expected);
})->with([
    'email' => ['Write to info@uams.edu', 'Write to&nbsp;<a class="contact-link" href="mailto:info@uams.edu">info@uams.edu</a>'],
    'phone' => ['Call (501) 686-6080', 'Call <a class="contact-link" href="tel:+15016866080">(501)&nbsp;686-6080</a>'],
    'extension' => ['Call 501-686-6080, ext. 123', 'Call <a class="contact-link" href="tel:+15016866080;ext=123">501-686-6080, ext.&nbsp;123</a>'],
]);

it('reads a field value, and prints nothing for a value that is not text', function (mixed $value, string $expected): void {
    expect(linkContactDetails($value))->toBe($expected);
})->with([
    'field value' => [new Value('info@uams.edu', 'body'), '<a class="contact-link" href="mailto:info@uams.edu">info@uams.edu</a>'],
    'nothing' => [null, ''],
    'a list' => [['info@uams.edu'], ''],
    'text that is not valid UTF-8' => ["\xC3\x28 info@uams.edu", ''],
]);

it('still links an address beside a very long word', function (string $part): void {
    $word = str_repeat($part, 20000);

    expect(linkContactDetails("{$word} info@uams.edu"))->toBe($word.' <a class="contact-link" href="mailto:info@uams.edu">info@uams.edu</a>');
})->with(['letters' => ['a'], 'letters and periods' => ['a.'], 'digits and hyphens' => ['501-']]);

it('reads only the text between two numbers for the label of the second', function (): void {
    $out = linkContactDetails('501-686-6080, 501-686-6081 and fax');

    expect(substr_count($out, '<a class="contact-link"'))->toBe(2);
});

it('keeps the text around a web address and links the number after it', function (): void {
    expect(linkContactDetails('See www.uams.edu/501-686-6080 or call 501-686-6081 today'))
        ->toBe('See www.uams.edu/501-686-6080 or call <a class="contact-link" href="tel:+15016866081">501-686-6081</a> today');
});
