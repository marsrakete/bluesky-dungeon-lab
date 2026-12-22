<?php
declare(strict_types=1);

/** Erstellt ein geschlossenes Objektschema aus Eigenschaften und Pflichtfeldern. Rückgabe JSON-Schema als Array. */
function schema(array $fields, array $required = []): array {
    return ['type'=>'object','properties'=>(object)$fields,'required'=>$required,'additionalProperties'=>false];
}

/** Liefert die Werkzeugbeschreibungen samt OAuth-Scope und Eingabeschemata. Keine Parameter. */
function toolList(): array {
    $str = ['type'=>'string'];
    $changes = schema(['title'=>$str,'text'=>$str,'ending'=>['type'=>'boolean'],
        'exits'=>['type'=>'array','items'=>schema(['label'=>$str,'to'=>$str],['label','to'])]]);
    $changes['minProperties'] = 1;
    $fields = ['id'=>$str,'revision'=>['type'=>'integer','minimum'=>1],'sceneId'=>$str,'changes'=>$changes];
    $tools = [
        ['name'=>'list_projects','description'=>'Listet Entwürfe mit ID und Revision.','inputSchema'=>schema([])],
        ['name'=>'read_project','description'=>'Liest alle Szenen mit Medienmetadaten und Revision.','inputSchema'=>schema(['id'=>$str],['id'])],
        ['name'=>'update_scene','description'=>'Ändert nur angegebene Felder einer Szene. exits ersetzt alle Ausgänge, nur auf ausdrücklichen Wunsch. Bei Konflikt erneut lesen und abstimmen.',
            'inputSchema'=>schema($fields,array_keys($fields))]
    ];
    foreach ($tools as &$tool) {
        $tool['annotations'] = ['readOnlyHint'=>$tool['name'] !== 'update_scene','destructiveHint'=>$tool['name'] === 'update_scene','openWorldHint'=>false];
        $tool['securitySchemes'] = [['type'=>'oauth2','scopes'=>['dungeon']]];
    }
    return $tools;
}

/** Bearbeitet eine authentifizierte MCP-Anfrage. Eingabe Konfiguration und PDO. Antwort per HTTP, keine Rückkehr. */
function mcp(array $config, PDO $db): never {
    if (!preg_match('/^Bearer ([a-f0-9]{64})$/iD',$_SERVER['HTTP_AUTHORIZATION'] ?? '',$m) || !validGrant($db,'access',$m[1])) {
        header('WWW-Authenticate: Bearer resource_metadata="'.$config['origin'].'/.well-known/oauth-protected-resource/mcp", scope="dungeon"');
        respond(['error'=>'unauthorized'],401);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond([],405);
    $req = requestBody();
    $id = $req['id'] ?? null;
    $reply = ['jsonrpc'=>'2.0','id'=>$id];
    $method = $req['method'] ?? '';
    $params = $req['params'] ?? [];
    if (($req['jsonrpc'] ?? '') !== '2.0' || !is_string($method) || $method === '') {
        respond($reply+['error'=>['code'=>-32600,'message'=>'Invalid Request']]);
    }
    if (!isset($req['id'])) {
        http_response_code(202);
        exit;
    }
    if ($method === 'initialize') {
        $version = $params['protocolVersion'] ?? '';
        if (!in_array($version,['2025-03-26','2025-06-18','2025-11-25'],true)) $version = '2025-11-25';
        $result = ['protocolVersion'=>$version,'capabilities'=>['tools'=>(object)[]],'serverInfo'=>['name'=>'dungeon-lab','version'=>'1.0']];
    } elseif ($method === 'ping') $result = (object)[];
    elseif ($method === 'tools/list') $result = ['tools'=>toolList()];
    elseif ($method === 'tools/call') {
        try {
            $name = $params['name'] ?? '';
            $args = $params['arguments'] ?? [];
            check(is_array($args));
            if ($name === 'list_projects') $out = ['projects'=>projects($db)];
            elseif ($name === 'read_project') $out = readProject($db,$args['id'] ?? '');
            elseif ($name === 'update_scene') {
                check(is_string($args['id'] ?? null) && is_string($args['sceneId'] ?? null) && is_int($args['revision'] ?? null));
                $out = patchScene($db,$args);
            } else throw new DomainException('Werkzeug unbekannt');
            $result = ['content'=>[['type'=>'text','text'=>encode($out)]],'structuredContent'=>$out];
        } catch (DomainException $e) {
            $result = ['isError'=>true,'content'=>[['type'=>'text','text'=>$e->getMessage()]]];
        }
    } else respond($reply+['error'=>['code'=>-32601,'message'=>'Method not found']]);
    respond($reply+['result'=>$result]);
}
