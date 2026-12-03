# Upgrading to 5.0

ModelManager 5.0 runs on Foundation 5.0. Read the sections that match what your application does:

- Foundation 5.0 changes the converters your models use (section 1): read its own upgrade guide.
- Test suites built on the `Tester\*` helpers move from atoum to PHPUnit (section 2).
- `PgEntity`, the converter of rows and composite types, reads and writes them as PostgreSQL does (section 3).
- Subclasses of `FlexibleEntity` that used `$hasMethods` or `fillHasMethods()` must be updated (section 4).

## 1. Foundation 5.0

`conserto/pomm-foundation` is now declared in `require` with `^5.0` (it was only a development dependency, so the version came from your application). Models convert their values with Foundation's converters, so every change listed in [Foundation's UPGRADE-5.0.md](https://github.com/Conserto/pomm-foundation/blob/main/UPGRADE-5.0.md) applies to them. The ones most likely to show in a model:

- Integer, boolean and date fields follow PostgreSQL (Foundation section 8): a value PHP used to alter silently (`'abc'` written to an `int4` field, `'2024-02-30'` to a `date` field, `1` to a `bool` field) now raises an error. Look at `insertOne()`, `updateOne()`, `updateByPk()` and `createAndSave()` calls fed by request or import data.
- `PgBackedEnum` is replaced with `PgEnum` where you register your enum converters (Foundation section 9).
- Untyped parameters (`$*`, `$1`) in your own queries refuse arrays, `DateTime` objects and resources (Foundation section 11). The model methods only use typed parameters (`$*::type`).
- Arrays and composite fields are read as PostgreSQL writes them (Foundation section 12): drop any workaround for backslashes, `'NULL'` elements or `''` read for a NULL text field.
- `connection:persist` is applied as documented (Foundation section 13): the default no longer opens persistent connections.
- Mixed case type names are quoted (Foundation section 14): the field types of a `RowStructure` must be the names PostgreSQL reports (`myenum`, not `MyEnum`, for a type created as `myenum`).

## 2. Test base classes

atoum is replaced with PHPUnit 11.5, as in Foundation:

| Removed (4.x) | Replacement (5.0) |
|---|---|
| `PommProject\ModelManager\Tester\ModelSessionAtoum` | `PommProject\ModelManager\Tester\ModelSessionTestCase` |
| `PommProject\ModelManager\Tester\VanillaSessionAtoum` | `PommProject\ModelManager\Tester\VanillaSessionTestCase` |

Both extend Foundation's `FoundationSessionTestCase` / `VanillaSessionTestCase`, hence `PHPUnit\Framework\TestCase`. `buildSession()` and the abstract `initializeSession()` are unchanged, except that `buildSession()` declares it returns a `PommProject\ModelManager\Session`, so `getModel()` and `getModelLayer()` are known to static analysers.

```diff
-use PommProject\ModelManager\Tester\ModelSessionAtoum;
+use PommProject\ModelManager\Tester\ModelSessionTestCase;

-class UserModelTest extends ModelSessionAtoum
+final class UserModelTest extends ModelSessionTestCase
 {
     protected function initializeSession(Session $session): void { /* … */ }
 }
```

Sessions built with `buildSession()` open their own connection and are shut down after each test: build one per test, never share them between tests. Rewriting the assertions, the scenarios and the composer scripts is described in sections 2 to 5 of [Foundation's UPGRADE-5.0.md](https://github.com/Conserto/pomm-foundation/blob/main/UPGRADE-5.0.md).

Contributors to ModelManager: its own tests moved from the `PommProject\ModelManager\Test\` namespace to `PommProject\ModelManager\Tests\` (`*Test.php` files, `BaseTest` renamed `BaseTestCase`), and run with `composer test` or `vendor/bin/phpunit`.

## 3. `PgEntity` reads and writes rows as PostgreSQL does

`PgEntity` converts rows and composite values into entities: the rows of a model's relation used as a field of another model, or a composite type with its own structure. It split the text on its commas and wrote it with its own quoting, which lost or altered values. It now uses Foundation's `CompositeLiteral` and `PgTypeName`, as `PgComposite` does.

Reading (`fromPg()`):

- A field holding a backslash is read as stored: it used to be doubled. A NULL text field is read `null`: it used to be read `''`.
- A text with another number of fields than the structure raises a `ConverterException`. It used to give wrong values or an undefined index.
- A text that does not start with `(` is read as a JSON object keyed by field name (the result of `json_build_object()` or `to_json()`), as before. A row with a single numeric field, such as `(1)`, used to be taken for JSON and failed. A text that is neither a composite literal nor a JSON object raises a `ConverterException`.
- An empty text is still read `null`.

Writing:

- A `$*::type` parameter (`toPgStandardFormat()`) holding a backslash, a parenthesis or a lone quote is written so that PostgreSQL reads it back: backslashes were lost, and parentheses or a lone quote made PostgreSQL reject the value. Quotes are now escaped with a backslash (`\"`) instead of being doubled (`""`): both are valid, but code comparing the output with a fixed text must expect the new one.
- The fields are written in the order of the structure, whatever the order of the entity's fields: a field missing from the entity is written NULL, and a field outside the structure (a computed field, for instance) is left out. Values used to be written in the entity's order, so they could land in the wrong column, and an extra field made PostgreSQL reject the row. `PgEntity::getFields()`, which subclasses may override, returns the fields in this order.
- An array given instead of an entity is read by key, in any order, and must hold every field of the structure (`null` for a NULL one) and no other key, or a `ConverterException` is raised before the query is sent. Its values used to be written in the array's order whatever the keys: `['imaginary' => 2.0, 'real' => 1.5]` swapped the two fields, and a misspelt key (`'reel'` for `'real'`) went unnoticed. An array missing a field or holding an extra one was refused by PostgreSQL. A list (`[1.5, 2.0]`) still gives the fields in the structure's order; it must hold one value per field, and its values are now converted with the fields' types.
- `FlexibleEntity::extract()` adds the computed fields (`hasXxx()` methods) and turns nested entities into arrays: an array built from it holds keys outside the structure, and is refused when it is written as a composite value. Pass the entity itself, or keep only the structure's fields.
- `toPg()` quotes the type name when it mixes upper and lower case (`row(…)::"MyType"`, `NULL::"MyType"`), as Foundation's converters do (Foundation section 14).

Code that worked around the former reading (unescaping backslashes, turning `''` back into `null`) must drop the workaround.

## 4. `FlexibleEntity::$hasMethods`

`FlexibleEntity` lists the custom `hasXxx()` methods of an entity class once, to add the matching computed fields to `extract()` and `getIterator()`. The list was a single static property shared by every entity class: once filled by one class, the others used it, and their computed fields were missing or wrong. It is now kept per class.

- `protected static ?array $hasMethods` is now `private static array $hasMethods`, keyed by class name. Subclasses must not use it.
- `protected static function fillHasMethods(FlexibleEntity $entity): void` is replaced with `protected static function getHasMethods(FlexibleEntity $entity): array`, which returns the method names (without `has`) instead of storing them. A subclass overriding `fillHasMethods()` to change the list must override `getHasMethods()` and return it.
