<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\RemoteDocument;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Tools\Request as ToolRequest;
use Sunrice\Admin\Media\Media;
use Sunrice\Admin\Media\MediaConfig;
use Sunrice\Admin\Media\MediaFolder;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Attachments\AttachmentParts;
use Sunrice\AiAssistant\Attachments\AttachmentText;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\Write\SaveAttachment;

beforeEach(function () {
    Storage::fake('local');
});

/** A zipped Office file with these parts. */
function office(string $name, array $parts): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'aia').'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($parts as $part => $xml) {
        $zip->addFromString($part, $xml);
    }
    $zip->close();

    return new UploadedFile($path, $name, null, null, true);
}

function xlsxFile(): UploadedFile
{
    $row = fn (int $r, array $cells) => '<row r="'.$r.'">'.implode('', array_map(fn ($v) => '<c t="inlineStr"><is><t>'.$v.'</t></is></c>', $cells)).'</row>';
    $sheet = fn (array $rows) => '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.implode('', $rows).'</sheetData></worksheet>';
    $products = [$row(1, ['SKU', 'Name', 'Price'])];
    for ($i = 1; $i <= 40; $i++) {
        $products[] = $row($i + 1, ['SKU-'.$i, 'Chair '.$i, (string) (100 * $i)]);
    }

    return office('stock.xlsx', [
        '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>',
        'xl/workbook.xml' => '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Products" sheetId="1" r:id="rId1"/><sheet name="Notes" sheetId="2" r:id="rId2"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="worksheets/sheet2.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml' => $sheet($products),
        'xl/worksheets/sheet2.xml' => $sheet([$row(1, ['Note']), $row(2, ['Restock in May'])]),
    ]);
}

function docxFile(): UploadedFile
{
    return office('brief.docx', [
        '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
        'word/document.xml' => '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Spring campaign brief</w:t></w:r></w:p><w:p><w:r><w:t>Discount all sofas by 10%.</w:t></w:r></w:p></w:body></w:document>',
    ]);
}

/** A file whose type is read from its content (fake files take it from the name). */
function realFile(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'aia');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

function pdfFile(): UploadedFile
{
    $stream = 'BT /F1 12 Tf 20 160 Td (Quarterly report) Tj 0 -16 Td (Sales rose 12%.) Tj ET';
    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        4 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Resources << /Font << /F1 3 0 R >> >> /Contents 5 0 R >>',
        5 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $i => $body) {
        $offsets[] = strlen($pdf);
        $pdf .= "{$i} 0 obj\n{$body}\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

    return realFile('report.pdf', $pdf);
}

function upload(UploadedFile $file): TestResponse
{
    return test()->post('/admin/ai-assistant/attachments', ['file' => $file], ['Accept' => 'application/json']);
}

/** A chat body with these uploaded files attached. */
function chatWithFiles(string $text, array $uploads, array $extra = []): array
{
    $body = chatBody($text, $extra);
    foreach ($uploads as $u) {
        $body['messages'][0]['parts'][] = ['type' => 'file', 'mediaType' => $u['mediaType'], 'url' => $u['url'], 'filename' => $u['name']];
    }

    return $body;
}

it('takes images, PDF, Word, Excel, CSV and text files, privately per admin', function () {
    $user = admin('ai-assistant.use');

    foreach ([UploadedFile::fake()->image('sofa.png', 40, 40), pdfFile(), docxFile(), xlsxFile(),
        UploadedFile::fake()->createWithContent('stock.csv', "sku,qty\nA,1\n"), UploadedFile::fake()->createWithContent('notes.md', '# Notes'),
        UploadedFile::fake()->createWithContent('data.json', '{"a":1}'), UploadedFile::fake()->createWithContent('a.txt', 'hello')] as $file) {
        upload($file)->assertCreated()->assertJsonStructure(['id', 'url', 'name', 'mediaType', 'size']);
    }

    expect(Attachment::query()->count())->toBe(8)
        ->and(Attachment::query()->pluck('extension')->all())->toEqualCanonicalizing(['png', 'pdf', 'docx', 'xlsx', 'csv', 'md', 'json', 'txt']);
    $file = Attachment::query()->where('extension', 'png')->sole();
    expect($file->path)->toStartWith('ai-assistant/attachments/'.$user->id.'/')
        ->and($file->url())->toBe('/admin/ai-assistant/attachments/'.$file->id);
    Storage::disk('local')->assertExists($file->path);
});

it('refuses other types, files too big, and content that doesn\'t match its name', function () {
    admin('ai-assistant.use');

    foreach (['setup.exe' => 'MZ', 'page.html' => '<html></html>', 'photo.png' => 'not an image', 'report.pdf' => 'plain text', 'notes.txt' => "<?php\necho 'x';\n"] as $name => $content) {
        expect(upload(realFile($name, $content))->assertJsonValidationErrors('file')->status())->toBe(422, $name);
    }
    config(['ai-assistant.attachments.max_kb' => 1]);
    upload(UploadedFile::fake()->createWithContent('big.txt', str_repeat('a', 2048)))->assertUnprocessable();

    expect(Attachment::query()->count())->toBe(0);
});

it('needs the assistant permission to attach, and only the owner can open a file', function () {
    admin();
    upload(UploadedFile::fake()->createWithContent('a.txt', 'hello'))->assertForbidden();

    admin('ai-assistant.use');
    $url = upload(UploadedFile::fake()->createWithContent('a.txt', 'hello'))->json('url');
    expect($this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->streamedContent())->toBe('hello');

    admin('ai-assistant.use');
    $this->get($url)->assertNotFound();
});

it('reads CSV, every Excel sheet, Word and PDF as text, capped', function () {
    admin('ai-assistant.use');
    $text = fn (UploadedFile $file) => app(AttachmentText::class)->for(Attachment::query()->findOrFail(upload($file)->json('id')));

    expect($text(UploadedFile::fake()->createWithContent('stock.csv', "sku,qty\nA,1\nB,2\n")))->toContain('3 row(s)')->toContain('sku,qty')->toContain('B,2');

    config(['ai-assistant.attachments.sheet_rows' => 5]);
    expect($text(xlsxFile()))
        ->toContain('2 sheet(s): Products, Notes.')
        ->toContain('## Sheet: Products (41 rows)')->toContain('SKU,Name,Price')->toContain('SKU-5,"Chair 5",500')->not->toContain('SKU-6,')
        ->toContain('(first 5 rows of 41)')
        ->toContain('## Sheet: Notes (2 rows)')->toContain('Restock in May');

    expect($text(docxFile()))->toContain('Spring campaign brief')->toContain('Discount all sofas by 10%.');
    expect($text(pdfFile()))->toContain('Sales rose 12%.');

    config(['ai-assistant.attachments.text_kb' => 1]);
    expect($text(UploadedFile::fake()->createWithContent('long.txt', str_repeat("line of text\n", 400))))->toContain('(truncated, 1 KB of 5 KB)');
});

it('sends images as images, a PDF as text to a model that doesn\'t take PDFs, and a spreadsheet as text', function () {
    admin('ai-assistant.use');
    $files = [upload(UploadedFile::fake()->image('sofa.png', 40, 40))->json(), upload(pdfFile())->json(), upload(xlsxFile())->json()];
    $seen = [];
    StoreAssistant::fake(function (string $prompt, $attachments, $provider, $model) use (&$seen) {
        $seen = ['prompt' => $prompt, 'attachments' => $attachments->all(), 'model' => $model];

        return 'Got them.';
    });

    $body = $this->post('/admin/ai-assistant/chat', chatWithFiles('Update the sofa from these', $files))->streamedContent();

    expect(streamedText($body))->toBe('Got them.')
        ->and($seen['model'])->toBe('meta/muse-ember-1.1:free')
        ->and($seen['attachments'])->toHaveCount(1)
        ->and($seen['attachments'][0])->toBeInstanceOf(Base64Image::class)
        ->and($seen['prompt'])->toStartWith('Update the sofa from these')
        ->toContain('name="report.pdf"')->toContain('Sales rose 12%.')
        ->toContain('name="stock.xlsx"')->toContain('SKU,Name,Price')->toContain('id="'.$files[0]['id'].'"');
});

it('sends a PDF as a file to a model that takes PDFs, and only a note for an image to one that can\'t see', function () {
    config(['ai-assistant.attachments.pdf_models' => ['meta/*'], 'ai-assistant.attachments.image_models' => []]);
    admin('ai-assistant.use');
    $files = [upload(UploadedFile::fake()->image('sofa.png', 40, 40))->json(), upload(pdfFile())->json()];
    $seen = [];
    StoreAssistant::fake(function (string $prompt, $attachments) use (&$seen) {
        $seen = ['prompt' => $prompt, 'attachments' => $attachments->all()];

        return 'ok';
    });

    $this->post('/admin/ai-assistant/chat', chatWithFiles('Read this', $files))->streamedContent();

    expect($seen['attachments'])->toHaveCount(1)
        ->and($seen['attachments'][0])->toBeInstanceOf(Base64Document::class)
        ->and($seen['prompt'])->toContain('can\'t see images')->not->toContain('Sales rose 12%.');
});

it('keeps only links in the conversation, never file content', function () {
    admin('ai-assistant.use');
    $files = [upload(UploadedFile::fake()->image('sofa.png', 40, 40))->json(), upload(xlsxFile())->json()];
    StoreAssistant::fake(['ok']);

    $this->post('/admin/ai-assistant/chat', chatWithFiles('Use these', $files))->streamedContent();

    $row = DB::table('agent_conversation_messages')->where('role', 'user')->sole();
    expect($row->content)->toBe('Use these')
        ->and($row->attachments)->not->toContain('base64')
        ->and(array_column(json_decode($row->attachments, true), 'url'))->toBe([$files[0]['url'], $files[1]['url']])
        ->and(DB::table('agent_conversation_messages')->get()->implode('attachments'))->not->toContain('base64')
        ->and(Attachment::query()->whereNull('conversation_id')->count())->toBe(0);

    // Reopened, the chat shows the files as chips with their names and sizes.
    $ui = $this->getJson('/admin/ai-assistant/conversations/'.$row->conversation_id)->json('messages.0.parts');
    expect(collect($ui)->where('type', 'file')->pluck('filename')->all())->toBe(['sofa.png', 'stock.xlsx'])
        ->and(collect($ui)->where('type', 'file')->first()['providerMetadata']['aia']['size'])->toBeInt();
});

it('doesn\'t send a file again on later turns, only its name', function () {
    $user = admin('ai-assistant.use');
    $file = upload(xlsxFile())->json();
    $prompts = [];
    StoreAssistant::fake(function (string $prompt, $attachments) use (&$prompts) {
        $prompts[] = $prompt;

        return 'ok';
    });
    $first = $this->post('/admin/ai-assistant/chat', chatWithFiles('Check stock', [$file]))->streamedContent();
    preg_match('/"conversationId":"([^"]+)"/', $first, $m);
    $this->post('/admin/ai-assistant/chat', chatBody('And the cheapest?', ['conversation_id' => $m[1]]))->streamedContent();

    expect($prompts[0])->toContain('SKU-1,"Chair 1"')
        ->and($prompts[1])->toBe('And the cheapest?');

    // The whole history the model gets on that later turn.
    $history = [new UserMessage('Check stock', [(new RemoteDocument($file['url'], $file['mediaType']))->as('stock.xlsx')]), new AssistantMessage('ok'), new UserMessage('And the cheapest?')];
    $sent = (new AttachmentParts($user->id))->messages($history, 'meta/muse-ember-1.1:free');
    expect($sent[0]->content)->toBe("Check stock\n\n[Attached earlier, not shown again: stock.xlsx (id {$file['id']})]")
        ->and($sent[0])->not->toBeInstanceOf(UserMessage::class)
        ->and($sent[2]->content)->toBe('And the cheapest?');
});

it('refuses files in a message that weren\'t attached by this admin, or past the limits', function () {
    StoreAssistant::fake(['x']);
    admin('ai-assistant.use');
    $theirs = upload(UploadedFile::fake()->createWithContent('a.txt', 'secret'))->json();
    admin('ai-assistant.use');
    $mine = [upload(UploadedFile::fake()->createWithContent('b.txt', 'b'))->json(), upload(UploadedFile::fake()->createWithContent('c.txt', 'c'))->json()];

    expect(streamedText($this->post('/admin/ai-assistant/chat', chatWithFiles('Read', [$theirs]))->streamedContent()))->toContain('could not be found');

    $body = chatBody('Read');
    $body['messages'][0]['parts'][] = ['type' => 'file', 'mediaType' => 'image/png', 'url' => 'data:image/png;base64,'.base64_encode('x')];
    expect(streamedText($this->post('/admin/ai-assistant/chat', $body)->streamedContent()))->toContain('attach button');

    $body = chatBody('Read');
    $body['messages'][0]['parts'][] = ['type' => 'file', 'mediaType' => 'image/png', 'url' => 'https://example.com/x.png'];
    expect(streamedText($this->post('/admin/ai-assistant/chat', $body)->streamedContent()))->toContain('attach button');

    config(['ai-assistant.attachments.max_files' => 1]);
    expect(streamedText($this->post('/admin/ai-assistant/chat', chatWithFiles('Read', $mine))->streamedContent()))->toContain('At most 1 files');

    StoreAssistant::assertNeverPrompted();
});

it('answers files sent without words, skipping the topic check', function () {
    admin('ai-assistant.use');
    $file = upload(UploadedFile::fake()->createWithContent('a.txt', 'hello'))->json();
    StoreAssistant::fake(['Got it.']);

    expect(streamedText($this->post('/admin/ai-assistant/chat', chatWithFiles('', [$file]))->streamedContent()))->toBe('Got it.');
});

it('saves an attachment into the media library, in an "AI uploads" folder, only when asked', function () {
    Storage::fake(MediaConfig::disk());
    $user = admin('ai-assistant.use', 'ai-assistant.edit.content', 'sunrice.media.upload');
    $file = upload(UploadedFile::fake()->image('sofa.png', 40, 40))->json();
    expect(Media::query()->count())->toBe(0);
    app(AssistantContext::class)->user = $user;

    $result = json_decode((new SaveAttachment)->handle(new ToolRequest(['attachment_id' => $file['id'], 'alt' => 'Grey sofa'])), true);

    $media = Media::query()->sole();
    expect($result['media_id'])->toBe($media->id)
        ->and($media->filename)->toBe('sofa.png')
        ->and($media->alt)->toBe('Grey sofa')
        ->and(MediaFolder::query()->find($media->folder_id)?->name)->toStartWith('AI uploads ');

    // Not another admin's file, and not without the media permission.
    $other = admin('ai-assistant.use', 'ai-assistant.edit.content', 'sunrice.media.upload');
    app(AssistantContext::class)->user = $other;
    expect((new SaveAttachment)->handle(new ToolRequest(['attachment_id' => $file['id']])))->toContain('No attached file');
    expect((new SaveAttachment)->availableTo(admin('ai-assistant.use', 'ai-assistant.edit.content')))->toBeFalse();
});

it('deletes files never sent after a day, and keeps those of a chat with the chat', function () {
    admin('ai-assistant.use');
    $file = function (string $name, array $set): Attachment {
        $attachment = Attachment::query()->findOrFail(upload(UploadedFile::fake()->createWithContent($name, $name))->json('id'));
        $attachment->forceFill($set)->save();

        return $attachment;
    };
    $inChat = $file('a.txt', ['conversation_id' => (string) Str::uuid(), 'created_at' => now()->subYears(2)]);
    $unsent = $file('b.txt', ['created_at' => now()->subDays(2)]);
    $new = $file('c.txt', []);

    $this->artisan('ai-assistant:prune')->assertSuccessful();

    expect(Attachment::query()->pluck('id')->all())->toEqualCanonicalizing([$inChat->id, $new->id]);
    Storage::disk('local')->assertExists($inChat->path)->assertMissing($unsent->path);
});
