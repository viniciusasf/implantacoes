<?php

function gpJsonStorageDirectory(): string
{
    $configuredPath = getenv('APP_GP_JSON_STORAGE_PATH');
    $directory = is_string($configuredPath) && trim($configuredPath) !== ''
        ? trim($configuredPath)
        : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'implanta_gp_json_' . substr(hash('sha256', __DIR__), 0, 16);

    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Não foi possível criar o diretório privado dos JSONs.');
    }

    $realDirectory = realpath($directory);
    if ($realDirectory === false) {
        throw new RuntimeException('Não foi possível resolver o diretório privado dos JSONs.');
    }

    $documentRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($documentRoot !== false) {
        $normalizedDirectory = strtolower(rtrim(str_replace('\\', '/', $realDirectory), '/'));
        $normalizedDocumentRoot = strtolower(rtrim(str_replace('\\', '/', $documentRoot), '/'));
        if (
            $normalizedDirectory === $normalizedDocumentRoot
            || strpos($normalizedDirectory, $normalizedDocumentRoot . '/') === 0
        ) {
            throw new RuntimeException('O armazenamento dos JSONs precisa ficar fora da pasta pública do site.');
        }
    }

    return $realDirectory;
}

function gpJsonReadFile(string $path): ?string
{
    if (!is_file($path)) {
        return null;
    }

    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Não foi possível ler um arquivo do armazenamento JSON.');
    }
    if (!flock($handle, LOCK_SH)) {
        fclose($handle);
        throw new RuntimeException('Não foi possível bloquear um arquivo do armazenamento JSON para leitura.');
    }

    $contents = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    if ($contents === false) {
        throw new RuntimeException('Falha ao ler um arquivo do armazenamento JSON.');
    }

    return $contents;
}

function gpJsonWriteFile(string $path, string $contents): void
{
    $handle = @fopen($path, 'c+b');
    if ($handle === false) {
        throw new RuntimeException('Não foi possível gravar no armazenamento JSON.');
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        throw new RuntimeException('Não foi possível bloquear o armazenamento JSON para gravação.');
    }
    if (!ftruncate($handle, 0) || rewind($handle) === false) {
        flock($handle, LOCK_UN);
        fclose($handle);
        throw new RuntimeException('Não foi possível preparar o arquivo JSON para gravação.');
    }

    $length = strlen($contents);
    $offset = 0;
    while ($offset < $length) {
        $written = fwrite($handle, substr($contents, $offset));
        if ($written === false || $written === 0) {
            flock($handle, LOCK_UN);
            fclose($handle);
            throw new RuntimeException('Falha ao gravar o arquivo JSON completo.');
        }
        $offset += $written;
    }
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
}

function gpJsonNormalizeTarget(array $parameters): array
{
    $endpoint = $parameters['endpoint'] ?? 'implantacoes';
    if (!is_string($endpoint) && !is_numeric($endpoint)) {
        throw new RuntimeException('O endpoint da consulta JSON é inválido.');
    }
    $endpoint = trim((string) $endpoint);

    $readEndpoints = [
        'implantacoes',
        'chamados',
        'chamados_cliente',
        'acompanhamentos_cliente',
        'acompanhamentos_cliente_lote',
        'uso',
        'mesa',
        'cliente_detalhes',
        'cliente_detalhes_lote',
        'evento_comentarios_lote',
        'treinamentos_cliente',
    ];
    if (!in_array($endpoint, $readEndpoints, true)) {
        throw new RuntimeException('Esse endpoint não pode ser importado como leitura JSON.');
    }

    $parameters['endpoint'] = $endpoint;
    unset($parameters['forcar'], $parameters['somente_cache']);
    foreach ($parameters as $key => $value) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $key) || (!is_string($value) && !is_numeric($value))) {
            throw new RuntimeException('A consulta JSON contém parâmetros inválidos.');
        }
        $parameters[$key] = trim((string) $value);
    }
    ksort($parameters, SORT_STRING);

    return $parameters;
}

function gpJsonTargetFromQuery(array $parameters): array
{
    $normalized = gpJsonNormalizeTarget($parameters);
    $query = http_build_query($normalized, '', '&', PHP_QUERY_RFC3986);

    return [
        'parameters' => $normalized,
        'query' => $query,
        'key' => hash('sha256', $query),
    ];
}

function gpJsonTargetFromInput(string $input): array
{
    $input = trim($input);
    if ($input === '') {
        throw new RuntimeException('Informe a consulta da ponte para associar ao JSON.');
    }

    $questionMark = strpos($input, '?');
    if ($questionMark !== false) {
        $input = substr($input, $questionMark + 1);
    }
    $input = ltrim($input, '?');
    if ($input === '') {
        throw new RuntimeException('A consulta informada não contém parâmetros.');
    }

    parse_str($input, $parameters);
    if (!is_array($parameters)) {
        throw new RuntimeException('Não foi possível interpretar a consulta informada.');
    }

    return gpJsonTargetFromQuery($parameters);
}

function gpJsonImportPath(string $key): string
{
    return gpJsonStorageDirectory() . DIRECTORY_SEPARATOR . 'entry_' . $key . '.json';
}

function gpJsonSaveImport(array $target, array $response, string $fileName): void
{
    if (($response['sucesso'] ?? null) !== true || !array_key_exists('dados', $response)) {
        throw new RuntimeException('O arquivo deve conter uma resposta bem-sucedida da api_gestaopro_bridge.php, com sucesso e dados.');
    }

    $entry = [
        'target_query' => $target['query'],
        'imported_at' => date('Y-m-d H:i:s'),
        'file_name' => basename($fileName),
        'response' => $response,
    ];
    $contents = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($contents === false) {
        throw new RuntimeException('Não foi possível codificar os dados JSON importados.');
    }

    gpJsonWriteFile(gpJsonImportPath($target['key']), $contents);
}

function gpJsonFindImport(array $parameters): ?array
{
    $target = gpJsonTargetFromQuery($parameters);
    $contents = gpJsonReadFile(gpJsonImportPath($target['key']));
    if ($contents === null) {
        // Respostas da Mesa podem ser importadas com diferentes combinações de seções.
        // Quando o JSON contém os dados solicitados, use-o mesmo que a combinação
        // tenha sido salva em outra ordem ou com outras seções adicionais.
        if (($target['parameters']['endpoint'] ?? null) === 'mesa') {
            $usuarioSolicitado = (string) ($target['parameters']['usuario'] ?? '');
            $secoesSolicitadas = array_filter(array_map('trim', explode(',', (string) ($target['parameters']['secoes'] ?? ''))));

            foreach (gpJsonListImports() as $entry) {
                parse_str((string) ($entry['target_query'] ?? ''), $entryParameters);
                if (($entryParameters['endpoint'] ?? null) !== 'mesa') {
                    continue;
                }
                if ($usuarioSolicitado !== '' && (string) ($entryParameters['usuario'] ?? '') !== $usuarioSolicitado) {
                    continue;
                }

                $response = $entry['response'] ?? null;
                $dados = $response['dados'] ?? null;
                if (!is_array($response) || ($response['sucesso'] ?? null) !== true || !is_array($dados)) {
                    continue;
                }

                $todasSecoesPresentes = true;
                foreach ($secoesSolicitadas as $secao) {
                    if (!array_key_exists($secao, $dados)) {
                        $todasSecoesPresentes = false;
                        break;
                    }
                }
                if ($todasSecoesPresentes) {
                    return $entry;
                }
            }
        }
        return null;
    }

    $entry = json_decode($contents, true);
    if (
        !is_array($entry)
        || ($entry['target_query'] ?? null) !== $target['query']
        || !is_array($entry['response'] ?? null)
        || ($entry['response']['sucesso'] ?? null) !== true
        || !array_key_exists('dados', $entry['response'])
    ) {
        throw new RuntimeException('O arquivo JSON importado está inválido ou corrompido.');
    }

    return $entry;
}

function gpJsonListImports(): array
{
    $files = glob(gpJsonStorageDirectory() . DIRECTORY_SEPARATOR . 'entry_*.json');
    if ($files === false) {
        throw new RuntimeException('Não foi possível listar os JSONs importados.');
    }

    $entries = [];
    foreach ($files as $file) {
        $contents = gpJsonReadFile($file);
        $entry = $contents === null ? null : json_decode($contents, true);
        if (!is_array($entry) || !is_string($entry['target_query'] ?? null)) {
            throw new RuntimeException('Um arquivo do armazenamento JSON está inválido ou corrompido.');
        }
        $entries[] = $entry;
    }

    usort($entries, static function (array $left, array $right): int {
        return strcmp((string) ($left['target_query'] ?? ''), (string) ($right['target_query'] ?? ''));
    });

    return $entries;
}

function gpJsonDeleteImport(string $targetInput): bool
{
    $target = gpJsonTargetFromInput($targetInput);
    $path = gpJsonImportPath($target['key']);
    if (!is_file($path)) {
        return false;
    }
    if (!unlink($path)) {
        throw new RuntimeException('Não foi possível remover o JSON importado.');
    }

    return true;
}

function gpJsonSourceEnabled(): bool
{
    $path = gpJsonStorageDirectory() . DIRECTORY_SEPARATOR . 'source_mode.json';
    $contents = gpJsonReadFile($path);
    if ($contents === null) {
        return false;
    }

    $state = json_decode($contents, true);
    if (!is_array($state) || !array_key_exists('json_only', $state)) {
        throw new RuntimeException('A configuração da fonte JSON está inválida ou corrompida.');
    }

    return $state['json_only'] === true;
}

function gpJsonSetSourceEnabled(bool $enabled): void
{
    $path = gpJsonStorageDirectory() . DIRECTORY_SEPARATOR . 'source_mode.json';
    $contents = json_encode(['json_only' => $enabled], JSON_UNESCAPED_UNICODE);
    if ($contents === false) {
        throw new RuntimeException('Não foi possível codificar a configuração da fonte JSON.');
    }
    gpJsonWriteFile($path, $contents);
}
