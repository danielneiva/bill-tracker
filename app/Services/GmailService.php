<?php

namespace App\Services;

use App\Models\Bill;
use Illuminate\Support\Carbon;
use Webklex\IMAP\Facades\Client as ImapClient;
use Webklex\PHPIMAP\Message;
use Webklex\PHPIMAP\Support\MessageCollection;

class GmailService
{
    public function isConfigured(): bool
    {
        return !empty(config('gmail.username'))
            && !empty(config('gmail.password'));
    }

    /**
     * Search Gmail for messages matching a bill's gmail_query since a given date.
     *
     * Uses the X-GM-RAW IMAP extension so the full Gmail search syntax
     * (from:, subject:, label:, category:, etc.) is available.
     */
    public function searchMessages(Bill $bill, ?Carbon $since = null, int $maxResults = 100): MessageCollection
    {
        $client = ImapClient::make([
            'host' => config('gmail.host'),
            'port' => config('gmail.port'),
            'encryption' => config('gmail.encryption'),
            'username' => config('gmail.username'),
            'password' => config('gmail.password'),
            'protocol' => 'imap',
            'validate_cert' => true,
        ]);

        $client->connect();

        $folder = $client->getFolder('INBOX');

        // Prefer "All Mail" so X-GM-RAW can find messages in any label/tab
        $allMail = $client->getFolder('[Gmail]/All Mail')
            ?? $client->getFolder('[Gmail]/Todos os e-mails'); // pt-BR locale

        if ($allMail) {
            $folder = $allMail;
        }

        $rawQuery = trim($bill->gmail_query);

        if ($since) {
            $rawQuery .= ' after:' . $since->format('Y/m/d');
        }

        return $folder->query()
            ->where('CUSTOM X-GM-RAW "' . addcslashes($rawQuery, '"') . '"')
            ->setFetchBody(true)
            ->limit($maxResults)
            ->get();
    }

    /**
     * Save PDF attachments from a message to a given directory.
     *
     * @return array<int, string> List of saved file paths
     */
    public function saveAttachments(Message $message, string $directory): array
    {
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $saved = [];

        foreach ($message->getAttachments() as $attachment) {
            $extension = strtolower($attachment->getExtension() ?? '');

            if ($extension !== 'pdf') {
                continue;
            }

            $filename = $attachment->name ?: ('attachment_' . time() . '.pdf');

            if ($attachment->save($directory, $filename)) {
                $saved[] = $directory . DIRECTORY_SEPARATOR . $filename;
            }
        }

        return $saved;
    }
}