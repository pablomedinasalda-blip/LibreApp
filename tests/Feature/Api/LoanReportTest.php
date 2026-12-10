<?php

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Laravel\Sanctum\Sanctum;

function reportTestBook(string $title): Book
{
    $category = Category::create([
        'name' => 'Category ' . uniqid(),
        'slug' => 'category-' . uniqid(),
    ]);

    $author = Author::create([
        'name' => 'Author ' . uniqid(),
    ]);

    return Book::create([
        'category_id' => $category->id,
        'author_id' => $author->id,
        'title' => $title,
        'isbn' => 'ISBN-' . uniqid(),
        'copies_total' => 3,
        'copies_available' => 3,
        'active' => true,
    ]);
}

function reportTestLoan(User $user, Book $book): Loan
{
    return Loan::create([
        'book_id' => $book->id,
        'user_id' => $user->id,
        'status' => 'pending',
        'loan_date' => now()->toDateString(),
        'due_date' => now()->addDays(15)->toDateString(),
        'notes' => 'Report test',
    ]);
}

test('admin can download Excel and PDF loan reports', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $reader = User::factory()->create(['role' => 'reader']);
    $book = reportTestBook('Excel PDF Test Book');

    reportTestLoan($reader, $book);

    Sanctum::actingAs($admin);

    $excel = $this->get('/api/v1/reports/loans/excel');

    $excel->assertOk();

    expect($excel->baseResponse)
        ->toBeInstanceOf(BinaryFileResponse::class);

    expect($excel->baseResponse->headers->get('content-type'))
        ->toContain('spreadsheetml.sheet');

    $excelPath = $excel->baseResponse->getFile()->getPathname();

    expect(is_file($excelPath))->toBeTrue();

    $spreadsheet = IOFactory::load($excelPath);
    $rows = $spreadsheet->getActiveSheet()->toArray();
    $spreadsheet->disconnectWorksheets();

    expect(json_encode($rows))->toContain('Excel PDF Test Book');

    $pdf = $this->get('/api/v1/reports/loans/pdf');

    $pdf->assertOk();

    expect($pdf->baseResponse->headers->get('content-type'))
        ->toContain('application/pdf');

    expect($pdf->getContent())->toStartWith('%PDF');
});

test('reader Excel report contains only their own loans', function () {
    $reader = User::factory()->create(['role' => 'reader']);
    $otherReader = User::factory()->create(['role' => 'reader']);

    $ownBook = reportTestBook('OWN_READER_BOOK');
    $otherBook = reportTestBook('OTHER_READER_BOOK');

    reportTestLoan($reader, $ownBook);
    reportTestLoan($otherReader, $otherBook);

    Sanctum::actingAs($reader);

    $response = $this->get('/api/v1/reports/loans/excel');

    $response->assertOk();

    $path = $response->baseResponse->getFile()->getPathname();

    $spreadsheet = IOFactory::load($path);
    $rows = $spreadsheet->getActiveSheet()->toArray();
    $spreadsheet->disconnectWorksheets();

    $content = json_encode($rows);

    expect($content)
        ->toContain('OWN_READER_BOOK')
        ->not->toContain('OTHER_READER_BOOK');
});

test('loan reports require authentication', function () {
    $this->getJson('/api/v1/reports/loans/excel')->assertUnauthorized();
    $this->getJson('/api/v1/reports/loans/pdf')->assertUnauthorized();
});
