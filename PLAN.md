# Plan: JSON-Schema-validierte `json_decode()`-Werte mit PHPStan Level 10

## Ziel

Eine PHP-Library, die den Rückgabewert von `json_decode(): mixed` gegen ein JSON Schema prüft und etwas zurückgibt, bei dem PHPStan (Level 10) den Inhalt statisch kennt. Es ist zunächst ein Proof of Concept, der klein bleibt.

## Kernproblem

Das JSON Schema gibt es erst zur Laufzeit, PHPStan braucht den Typ zur Analysezeit. Das Schema muss deshalb beides bedienen: zur Laufzeit prüfen, statisch den Typ liefern.

## Ansatz

Eine PHPStan-Extension (`DynamicMethodReturnTypeExtension`) liest dasselbe Schema zur Analysezeit, das zur Laufzeit validiert, und berechnet daraus den Rückgabetyp, z. B. `object{name: string, age?: int}`. Die Methoden geben zur Laufzeit `mixed` zurück. Ohne installierte Extension bleibt es bei `mixed`, das degradiert gutmütig.

Verworfene Alternativen: Codegenerierung von DTOs (existiert, z. B. swaggest), eine PHP-DSL mit Generics (kein echtes JSON Schema), die umgekehrte Richtung nach Valinor-Art (löst den Fall mit vorgegebenem Schema nicht).

## Existiert das schon?

Nach zwei Websuchen: nein, es wurde keine Extension gefunden, die ein JSON Schema liest und daraus den Typ der validierten Daten ableitet. Die Suche ist kein Beweis, dass es nichts gibt.

- [PHPStan-Discussion #5688](https://github.com/phpstan/phpstan/discussions/5688): genau dieses Problem. Der Maintainer empfahl eine eigene Klasse pro Endpoint und einen generischen `Validator<T>`, keine Schema→Typ-Extension.
- [amiut/phpstan-type-utilities](https://packagist.org/packages/amiut/phpstan-type-utilities): experimentell, leitet Array-Shapes aus PHPDoc ab, wandelt aber kein Schema in den Datentyp um.
- [PHPStan-Issue #11752](https://github.com/phpstan/phpstan/issues/11752): `json-string`-Typ, nur ein Proposal.
- Die Mechanik liefern [Dynamic Return Type Extensions](https://phpstan.org/developing-extensions/dynamic-return-type-extensions).

## Entscheidungen

| # | Thema | Entscheidung |
|---|---|---|
| Q1 | Datenform | Nur `stdClass` (`json_decode($json)` ohne `assoc`), Typ als Object-Shape. Array-Modus später oder gar nicht. |
| Q2 | Schema-Quelle | Dateipfad oder JSON-String (z. B. Nowdoc). In beiden Fällen muss das Argument für PHPStan konstant sein, sonst `mixed`. |
| Q3 | PHPStan | Nur `phpstan/phpstan ^2.1`, entwickelt gegen die aktuelle Version (derzeit 2.3.7). |
| Q4 | Nicht abbildbare Keywords | Lenient: still zum gröberen Typ weiten, kein PHPStan-Fehler. Ein strict-Modus kommt später. |
| Q5 | Paketzuschnitt | Ein Composer-Paket mit Extension, intern getrennt in `Runtime/` und `PHPStan/`. `phpstan/phpstan` bleibt `require-dev`, Einbindung über `extra.phpstan.includes` bzw. extension-installer. |
| Q6 | Validator-Backend | `opis/json-schema ^2.6`, Draft 2020-12 als Default, hinter einem kleinen eigenen Interface. |
| Q8 | `integer` und `1.0` | PoC bildet `integer` auf `int` ab. Bekannte, dokumentierte Lücke: `1.0` gilt als integer, `json_decode` liefert `float`. Test macht sie sichtbar. Phase 2 normalisiert solche Werte nach der Validierung. |
| Q9 | API | `final class SchemaValidator` im Namespace `Art4\PhpstanJsonSchemaValidator` mit zwei Instanzmethoden: `validateFile(mixed $data, string $schemaPath): mixed` und `validateJson(mixed $data, string $schemaJson): mixed`. Zwei Methoden, damit nicht geraten werden muss, ob ein String Pfad oder JSON ist. |
| Q10 | Fehler | `ValidationException` bei ungültigen Daten (alle Fehler mit JSON-Pointer-Pfad und Meldung), `InvalidSchemaException` bei fehlendem oder kaputtem Schema. Bei Erfolg kommen die Daten unverändert zurück. |
| Q11 | Keyword-Umfang PoC | `type` (auch als Liste, z. B. `["string","null"]`), `properties` mit `required`, `items`, `enum`, `const`, `anyOf`, `oneOf`, lokale `$ref`. Alles andere wird geweitet. |
| Q12 | `$ref` | Relative Datei-Refs (relativ zum Schema) und lokale `#/…`. Keine Remote-Refs. Opis muss zur Laufzeit dasselbe auflösen wie die Analyse. |
| Q13 | Tests | Konsistenztest: Beispieldokumente (gültig und ungültig) werden von Opis geprüft, gültige müssen vom berechneten Typ akzeptiert werden. Dazu `assertType()`-Tests pro Keyword. |
| Q14 | Reihenfolge | TDD von innen nach außen: `SchemaTypeMapper`, dann `SchemaValidator`, dann Extension. Jeder Schritt ein eigener Commit, `make qa` vor jedem Commit grün. |

## Mapping Schema → Typ (PoC)

| Schema | PHPStan-Typ |
|---|---|
| `string` / `boolean` / `null` | `string` / `bool` / `null` |
| `integer` | `int` (siehe Q8) |
| `number` | `int\|float` |
| `type` als Liste | Union der Einzeltypen |
| `enum` / `const` | Union von Literalen |
| `array` + `items` | `list<T>` |
| `object` + `properties` + `required` | `object{a: T, b?: U}` |
| `anyOf` / `oneOf` | Union |
| lokale und relative `$ref` | auflösen |
| alles andere (`format`, `pattern`, `if/then/else`, `not`, `allOf`, …) | auf den Basistyp weiten |

## Grundregeln

1. **Soundness:** Der Typ darf nie enger sein als das, was die Validierung garantiert. Im Zweifel weiter werden. Einzige bekannte Ausnahme im PoC ist Q8.
2. **Offene Objekte:** Ohne `additionalProperties: false` sind Extra-Keys erlaubt. Object-Shapes sind dafür offen, das ist beim Bau gegen die PHPStan-Version zu bestätigen.
3. **`default`** wird nicht angewendet, ein optionales Feld bleibt optional.

## Qualitätsregeln

- PHP läuft nur in Docker (`make …`), nie auf dem Host.
- 100 % Line-Coverage vom ersten Code an und dauerhaft (`make coverage-check`).
- Keine Git-Forge und keine CI: Alles muss lokal mit `make qa` grün sein.
- Details in `CLAUDE.md`.

## Offene Fakten (vor der Extension zu klären)

1. **Result-Cache:** Erkennt PHPStans Result-Cache eine geänderte Schema-Datei? Meines Wissens trackt PHPStan Abhängigkeiten nur auf PHP-Dateien. Falls nicht, ist das zu dokumentieren und ein Workaround zu suchen.
2. **Coverage der Extension:** Zählen PHPStans Typtests (`TypeInferenceTestCase`) innerhalb von PHPUnit in das Coverage-Gate? Davon hängt ab, wie die Extension zu 100 % gedeckt wird.
3. **Unsealed Shapes und optionale Object-Properties:** Unterstützung in der gewählten PHPStan-Version bestätigen.

## Phase 2 und später

- **Phase 2:** `allOf` (Intersection oder Merge), `int<min,max>`, `non-empty-*`, `prefixItems`, Normalisierung zu `int` (Q8), strict-Modus (Q4).
- **Später:** rekursive Schemas, Array-Modus, Typ-Alias oder Stub-Export (`@phpstan-import-type`), Remote-Refs bewusst nicht.
