<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Accept");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "OPTIONS") {
  http_response_code(204);
  exit;
}

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "GET") {
  $card = dirname(__DIR__) . "/.well-known/mcp/server-card.json";
  if (is_file($card)) {
    readfile($card);
    exit;
  }
  http_response_code(404);
  echo json_encode(["error" => "server card missing"]);
  exit;
}

$raw = file_get_contents("php://input") ?: "";
$body = json_decode($raw, true);
if (!is_array($body)) $body = [];
$id = $body["id"] ?? null;
$method = (string) ($body["method"] ?? "");
$params = is_array($body["params"] ?? null) ? $body["params"] : [];

function send_json(?string $id, array $result): void {
  echo json_encode(["jsonrpc" => "2.0", "id" => $id, "result" => $result], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function name_number(string $name): array {
  $map = [
    "A" => 1, "I" => 1, "J" => 1, "Q" => 1, "Y" => 1,
    "B" => 2, "K" => 2, "R" => 2,
    "C" => 3, "G" => 3, "L" => 3, "S" => 3,
    "D" => 4, "M" => 4, "T" => 4,
    "E" => 5, "H" => 5, "N" => 5, "X" => 5,
    "U" => 6, "V" => 6, "W" => 6,
    "O" => 7, "Z" => 7,
    "F" => 8, "P" => 8,
  ];
  $clean = strtoupper(preg_replace("/[^A-Za-z]/", "", $name) ?? "");
  if (strlen($clean) < 2) return ["error" => "Use at least two English letters."];
  $compound = 0;
  $len = strlen($clean);
  for ($i = 0; $i < $len; $i++) $compound += $map[$clean[$i]] ?? 0;
  $root = $compound;
  while ($root > 9 && $root !== 11 && $root !== 22) {
    $next = 0;
    foreach (str_split((string) $root) as $digit) $next += (int) $digit;
    $root = $next;
  }
  return ["name" => $clean, "compound" => $compound, "root" => $root, "system" => "chaldean"];
}

$pages = "Home https://chalodham.in/\nName numerology https://chalodham.in/name-numerology\nKundli https://chalodham.in/kundli\nTaxi https://chalodham.in/taxi\nHotels https://chalodham.in/hotels\nContact https://chalodham.in/contact\nFull list https://chalodham.in/llms.txt";

if ($method === "initialize") {
  send_json(is_string($id) || is_int($id) ? (string) $id : null, [
    "protocolVersion" => "2025-06-18",
    "serverInfo" => ["name" => "in.chalodham/site", "version" => "1.0.0"],
    "capabilities" => ["tools" => new stdClass()],
  ]);
}

if ($method === "notifications/initialized" || $method === "ping") {
  send_json(is_scalar($id) ? (string) $id : null, []);
}

if ($method === "tools/list") {
  send_json(is_scalar($id) ? (string) $id : null, [
    "tools" => [
      [
        "name" => "site_pages",
        "description" => "List the main public ChaloDham pages.",
        "inputSchema" => ["type" => "object", "properties" => new stdClass()],
      ],
      [
        "name" => "name_number",
        "description" => "Chaldean compound and root for a name written in Latin letters. Does not sell a report.",
        "inputSchema" => [
          "type" => "object",
          "properties" => ["name" => ["type" => "string", "description" => "Full name in English letters"]],
          "required" => ["name"],
        ],
      ],
    ],
  ]);
}

if ($method === "tools/call") {
  $tool = (string) ($params["name"] ?? "");
  $args = is_array($params["arguments"] ?? null) ? $params["arguments"] : [];
  if ($tool === "site_pages") {
    send_json(is_scalar($id) ? (string) $id : null, ["content" => [["type" => "text", "text" => $pages]], "isError" => false]);
  }
  if ($tool === "name_number") {
    $result = name_number((string) ($args["name"] ?? ""));
    $text = isset($result["error"]) ? $result["error"] : $result["name"] . " compound " . $result["compound"] . " root " . $result["root"];
    send_json(is_scalar($id) ? (string) $id : null, ["content" => [["type" => "text", "text" => $text]], "isError" => isset($result["error"])]);
  }
  http_response_code(400);
  echo json_encode(["jsonrpc" => "2.0", "id" => $id, "error" => ["code" => -32602, "message" => "Unknown tool"]]);
  exit;
}

http_response_code(400);
echo json_encode(["jsonrpc" => "2.0", "id" => $id, "error" => ["code" => -32601, "message" => "Method not found"]]);
