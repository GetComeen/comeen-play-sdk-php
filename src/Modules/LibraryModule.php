<?php

namespace ComeenPlay\SdkPhp\Modules;

use App\Signature\RequestSignatureGenerator;
use ComeenPlay\SdkPhp\Interfaces\IDisplay;
use function app;
use function http_build_query;

class LibraryModule
{
    use UseApiClient;

    public static function listFolders(IDisplay $display): array
    {
        return self::retryWithResign(
            ['api_key' => $display->getAPIKey()],
            fn($p) => app(RequestSignatureGenerator::class)->signRequestParameters($p),
            fn($signed) => self::createApiClient()->get("/display/list-folders?" . http_build_query($signed))->throw()->json()
        );
    }

    public static function uploadMedias($space_id, array $files)
    {
        $files = array_values($files);

        // The Manager checks each uploaded file against these signed hashes.
        $fileHashes = array_map(fn($file) => hash_file('sha256', $file->getRealPath()), $files);

        // Multipart fields are strings, so sign strings for the Manager to rebuild the same payload.
        $params = [
            'space_id' => (string) $space_id,
            'file_hashes' => $fileHashes,
        ];

        return self::retryWithResign(
            $params,
            fn($p) => app(RequestSignatureGenerator::class)->signRequestParameters($p),
            function ($signed) use ($files) {
                $request = self::createApiClient()->asMultipart();
                $handles = [];

                // Open fresh handles on each attempt: a retry over a consumed stream sends an empty part.
                try {
                    foreach ($files as $i => $file) {
                        $handles[] = $handle = fopen($file->getRealPath(), 'r');
                        $request = $request->attach("medias-$i", $handle, $file->getClientOriginalName());
                    }

                    return json_decode(
                        $request->post('/app-server/medias/upload', $signed)->throw()->body()
                    );
                } finally {
                    foreach ($handles as $handle) {
                        if (is_resource($handle)) {
                            fclose($handle);
                        }
                    }
                }
            }
        );
    }
}
