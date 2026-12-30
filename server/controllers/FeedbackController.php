<?php
declare(strict_types=1);

final class FeedbackController
{
    public static function store(Request $req): void
    {
        $name = trim((string) ($req->json['full_name'] ?? ''));
        $email = trim((string) ($req->json['email'] ?? ''));
        $category = trim((string) ($req->json['category'] ?? 'general'));
        $rating = (int) ($req->json['rating'] ?? 0);
        $message = trim((string) ($req->json['message'] ?? ''));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            Response::error('Full name must be between 2 and 120 characters.', 422, 'INVALID_NAME');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) {
            Response::error('Please enter a valid email address.', 422, 'INVALID_EMAIL');
        }
        if (!in_array($category, ['general', 'bug', 'suggestion', 'accessibility'], true)) {
            Response::error('Please select a valid feedback category.', 422, 'INVALID_CATEGORY');
        }
        if ($rating < 1 || $rating > 5) {
            Response::error('Rating must be between 1 and 5.', 422, 'INVALID_RATING');
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 1000) {
            Response::error('Message must be between 10 and 1000 characters.', 422, 'INVALID_MESSAGE');
        }

        $pdo = getPdo();
        $stmt = $pdo->prepare(<<<'SQL'
            INSERT INTO feedback (full_name, email, category, rating, message)
            VALUES (:name, :email, :category, :rating, :message)
            RETURNING id, submitted_at
        SQL);
        $stmt->execute([
            ':name' => $name,
            ':email' => $email,
            ':category' => $category,
            ':rating' => $rating,
            ':message' => $message,
        ]);
        $row = $stmt->fetch();

        Response::json([
            'message' => 'Thank you! Your feedback has been recorded.',
            'id' => (int) ($row['id'] ?? 0),
            'submitted_at' => $row['submitted_at'] ?? null,
        ], 201);
    }
}
