# Plan: JSON-Schema-validierte `json_decode()`-Werte mit PHPStan Level 10

## Ziel

Eine PHP-Library, die den Rückgabewert von `json_decode(): mixed` gegen ein JSON Schema prüft und etwas zurückgibt, bei dem PHPStan (Level 10) den Inhalt statisch kennt.

## Kernproblem

Das JSON Schema gibt es erst zur Laufzeit, PHPStan braucht den Typ zur Analysezeit. Das Schema muss deshalb beides bedienen: zur Laufzeit prüfen, statisch den Typ liefern.

## Lösungsansätze

| Ansatz | Prinzip | Pro | Contra |
|---|---|---|---|
| **A. PHPStan-Extension** (empfohlen) | `validate($data, 'user.schema.json')` gibt zur Laufzeit `mixed` zurück. Eine `DynamicMethodReturnTypeExtension` liest dasselbe Schema zur Analysezeit und berechnet den Typ, z. B. `object{name: string, age?: int}`. | Eine einzige Wahrheit, echtes JSON Schema, keine Codegenerierung | Schema-Argument muss für PHPStan konstant sein. Der Mapper Schema → Type ist die eigentliche Arbeit. |
| B. Codegen (DTOs aus Schema) | Build-Schritt erzeugt Klassen, die Validierung hydriert sie | Funktioniert ohne Extension, gute IDE-Unterstützung | Generierter Code, Build-Schritt, Schema-Drift. Gibt es schon (z. B. swaggest). |
| C. PHP-DSL mit Generics | `Schema::object(['name' => Schema::string()])` mit `@template`/`@return Schema<array{…}>` | Kein Plugin nötig | Kein echtes JSON Schema, doppelte Pflege bei externem Schema |
| D. Umgekehrte Richtung (Valinor-Stil) | PHPStan-Typ ist die Quelle, Schema wird abgeleitet | Existiert bereits (`cuyz/valinor`) | Löst das Problem nicht, wenn das Schema vorgegeben ist |

**Entscheidung: A.**

## Architektur (drei Schichten)

1. **Runtime-Validator:** dünner Wrapper um `opis/json-schema` oder `justinrainbow/json-schema`. Kein eigener Validator. Bei Fehlern Exception mit Pfad und Meldungen.
2. **`SchemaTypeMapper`:** reine Funktion Schema → PHPStan-`Type`. Hängt nur von `phpstan/phpstan` ab, isoliert testbar.
3. **Extension** (`phpstan-extension.neon`, `DynamicMethodReturnTypeExtension`, `DynamicStaticMethodReturnTypeExtension`): löst das Schema-Argument über `$scope->getType($arg)->getConstantStrings()` auf, lädt das Schema, ruft den Mapper auf. Bei nicht-konstantem Argument Fallback auf `mixed` (optional Fehler).

Ohne installierte Extension bleibt der Rückgabetyp `mixed`. Das ist sicher und degradiert gutmütig.

## Mapping Schema → Typ

| Schema | PHPStan-Typ |
|---|---|
| `string` / `boolean` / `null` | `string` / `bool` / `null` |
| `integer` | `int`, mit `minimum`/`maximum` als `int<min,max>` |
| `number` | `int\|float` |
| `enum` / `const` | Union von Literalen |
| `minLength ≥ 1` | `non-empty-string` |
| `array` + `items` | `list<T>`, bei `minItems ≥ 1` `non-empty-list<T>` |
| `prefixItems` | Listen-Shape `array{string, int}` |
| `object` + `properties` + `required` | Object-Shape `object{a: T, b?: U}` (bei `assoc=true` Array-Shape) |
| `anyOf` / `oneOf` | Union |
| `allOf` | Merge oder Intersection (schwierig) |
| `$ref` (lokal) | Auflösen, bei Rekursion `mixed` oder benannter Alias |
| `format`, `pattern`, `if/then/else`, `not`, `patternProperties`, `unevaluated*` | meist nicht ausdrückbar, auf Basistyp **widen** |

## Fallstricke

1. **Soundness:** Der Typ darf nie enger sein als das, was die Validierung garantiert. Im Zweifel weiter werden (`mixed`). Hauptregel.
2. **`integer` und `1.0`:** JSON Schema zählt `1.0` als integer, `json_decode` liefert `float`. Entweder nach der Validierung normalisieren oder `int|float`. Früh entscheiden.
3. **Offene Objekte:** Ohne `additionalProperties: false` sind Extra-Keys erlaubt. Ein versiegelter Array-Shape wäre unsound. Unsealed Shapes brauchen (Unterstützung in der Ziel-PHPStan-Version prüfen) oder `object{…}`.
4. **`stdClass` oder `array`:** Bei `assoc: true` wird `{}` zu `[]`, `type: object` schlägt bei naiven Validatoren fehl. Opis arbeitet mit `stdClass`. Primär `stdClass`/Object-Shapes, Array-Modus als Option.
5. **`default`:** Wird nicht angewendet, optionales Feld bleibt optional (`b?:`).
6. **Result-Cache:** PHPStan trackt Abhängigkeiten nur auf PHP-Dateien. Geänderte `.schema.json` kann Cache stale lassen. Dokumentieren, Workaround finden (noch zu verifizieren).
7. **Remote-`$ref`:** Zur Analysezeit nicht auflösbar. Nur lokale/relative Referenzen.
8. **Unsupported Keywords:** Policy nötig: *lenient* (still widen) oder *strict* (PHPStan-Fehler).

## Teststrategie

- Typ-Tests mit PHPStans `TypeInferenceTestCase` und `assertType()` pro Keyword.
- **Konsistenz-Test (wichtigster):** Aus dem Schema Beispielinstanzen erzeugen, gültige gegen den berechneten Typ prüfen. Findet unsound Mappings automatisch.
- Level 10 plus `strict-rules` auf den Testfällen selbst.

## Umfang / Phasen

- **MVP:** Primitive, Objekte mit `required`/`properties`, Listen, `enum`/`const`, `anyOf`/`oneOf`, lokale `$ref`, Policy lenient.
- **Danach:** Intersection bei `allOf`, int-Ranges, `non-empty-*`, `prefixItems`, strict-Modus.
- **Später:** rekursive Schemas, Array-Modus, Stub-/Alias-Generierung (`@phpstan-import-type`).

## Offene Entscheidungen

1. `stdClass` (Object-Shapes), Arrays oder beides?
2. Validator-Backend: Opis (Draft 2020-12) oder justinrainbow (Draft 4–7)?
3. Schema auch inline (PHP-Array/String) oder nur als Dateipfad?
4. Nur PHPStan 2.x oder auch 1.x?
5. Typ-Alias/Stub-Export zur Wiederverwendung des berechneten Typs?
