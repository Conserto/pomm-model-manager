# Upgrading to 5.0

ModelManager 5.0 runs on Foundation 5.0. Read the sections that match what your application does:

- Foundation 5.0 changes the converters your models use (section 1): read its own upgrade guide.
- Test suites built on the `Tester\*` helpers move from atoum to PHPUnit (section 2).
- `PgEntity`, the converter of rows and composite types, reads and writes them as PostgreSQL does (section 3).
- Subclasses of `FlexibleEntity` that used `$hasMethods` or `fillHasMethods()` must be updated (section 4).
- Classes extending ModelManager's classes, implementing `FlexibleEntityInterface` or analysed with PHPStan may need changes: return types, properties and generics are stricter (section 5).
- Notification channels, the alias of `updateWhere()` and generated code are escaped or checked (section 6), and some behaviours are worth knowing when values come from users (section 7).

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
- A text that does not start with `(` is read as a JSON object keyed by field name (the result of `json_build_object()` or `to_json()`), as before. A row with a single numeric field, such as `(1)`, used to be taken for JSON and failed. A text that is neither a composite literal nor a JSON object, or a JSON object with a numeric key, raises a `ConverterException`.
- A JSON object is converted field by field according to the structure, as a composite literal is. Booleans and `json` / `jsonb` fields are kept as JSON gives them, as before. What changes:
  - a field holding another entity (a nested row or composite type) is converted into that entity: it raised a `TypeError`;
  - an array field is converted element by element (an array of dates gives `DateTime` objects, an array of rows gives entities): it was kept as JSON gives it, with strings and arrays. An array field that is not a JSON array, or whose element type has no converter (an enum without converter), is still kept as JSON gives it;
  - a number is given by JSON decoding as a PHP integer or float, as before, then goes to its field's converter: cast the field to text in SQL to keep more digits than a float holds. A number out of float's range raises a `ConverterException`.
- A JSON object that does not hold the whole primary key (`json_build_object()` with some fields only, `{}`) gives an entity that the identity mapper does not track, with no status, as an entity of a structure without primary key (an object holding the whole primary key, even with some fields only, is merged into the entity already tracked): it used to raise an `InvalidArgumentException`.
- An empty text is still read `null`.

Writing:

- A `$*::type` parameter (`toPgStandardFormat()`) holding a backslash, a parenthesis or a lone quote is written so that PostgreSQL reads it back: backslashes were lost, and parentheses or a lone quote made PostgreSQL reject the value. Quotes are now escaped with a backslash (`\"`) instead of being doubled (`""`): both are valid, but code comparing the output with a fixed text must expect the new one.
- The fields are written in the order of the structure, whatever the order of the entity's fields: a field missing from the entity is written NULL, and a field outside the structure (a computed field, for instance) is left out. Values used to be written in the entity's order, so they could land in the wrong column, and an extra field made PostgreSQL reject the row. `PgEntity::getFields()`, which subclasses may override, returns the fields in this order.
- An array given instead of an entity is read by key, in any order, and must hold every field of the structure (`null` for a NULL one) and no other key, or a `ConverterException` is raised before the query is sent. Its values used to be written in the array's order whatever the keys: `['imaginary' => 2.0, 'real' => 1.5]` swapped the two fields, and a misspelt key (`'reel'` for `'real'`) went unnoticed. An array missing a field or holding an extra one was refused by PostgreSQL. A list (`[1.5, 2.0]`) still gives the fields in the structure's order; it must hold one value per field, and its values are now converted with the fields' types.
- `FlexibleEntity::extract()` adds the computed fields (`hasXxx()` methods) and turns nested entities into arrays: an array built from it holds keys outside the structure, and is refused when it is written as a composite value. Pass the entity itself, or keep only the structure's fields.
- `toPg()` casts a value of the structure's relation, whose type is named as PostgreSQL reports it (`RowStructure::getReportedTypeName()`) or by the entity class, to the relation as written (`row(…)::public."my-table"`, `NULL::"user".account`). A field type names a quoted relation without its quotes (`public.my-table`, `user.account`, `public.ORDER`), and such a name cannot always be quoted back: the cast was invalid SQL, or named another type (`public.order`). The relation must be valid SQL, as the model's queries already require (see "Generated code" in section 6), with its schema, since field types carry theirs: a relation written without quotes is folded to lower case, in the cast as in the queries. A structure generated by 4.x for a mixed case name (`public.MyType` for `public."MyType"`) should be regenerated: its queries fail, while its values keep the former cast to the type name, quoted. A value of another type the converter is registered for is cast to that type, quoted when it mixes upper and lower case (`row(…)::"MyType"`), as Foundation's converters do (Foundation section 14). An array of entities is still cast by Foundation's `PgArray`, which only quotes a mixed case name: for a name with another character, a reserved word or all in upper case, the array cast is invalid (`::public.my-table[]`, `::user.account[]`) or names another type (`::public.ORDER[]` reads `public.order[]`).

Code that worked around the former reading (unescaping backslashes, turning `''` back into `null`) must drop the workaround.

## 4. `FlexibleEntity::$hasMethods`

`FlexibleEntity` lists the custom `hasXxx()` methods of an entity class once, to add the matching computed fields to `extract()` and `getIterator()`. The list was a single static property shared by every entity class: once filled by one class, the others used it, and their computed fields were missing or wrong. It is now kept per class.

- `protected static ?array $hasMethods` is now `private static array $hasMethods`, keyed by class name. Subclasses must not use it.
- `protected static function fillHasMethods(FlexibleEntity $entity): void` is replaced with `protected static function getHasMethods(FlexibleEntity $entity): array`, which returns the method names (without `has`) instead of storing them. A subclass overriding `fillHasMethods()` to change the list must override `getHasMethods()` and return it.

## 5. Stricter types

The library is analysed by PHPStan at the highest level. Its declared types now say what the code does, which changes a few declarations.

### Fluent methods return `static`

Methods returning `$this` declare `static` instead of `self` or the class name. A subclass or an implementation overriding one of them must declare `static` too (or a narrower type), or PHP refuses to load it:

| Class | Methods |
|---|---|
| `FlexibleEntityInterface` | `hydrate()`, `status()` (`int\|static`) |
| `FlexibleContainer` | `hydrate()`, `checkAttribute()` |
| `StatefulEntityTrait` | `status()` (`int\|static`) |
| `ModifiedColumnEntityTrait` | `addModifiedColumn()`, `removeModifiedColumn()` |
| `Model` | `checkFlexibleEntity()` |
| `ModelTrait\ReadQueries` | `checkPrimaryKey()` |
| `ModelTrait\WriteQueries` | `insertOne()`, `updateOne()`, `deleteOne()` |
| `Projection` | `setField()`, `setFieldType()`, `unsetField()`, `unsetFields()` |
| `RowStructure` | `setDefinition()`, `inherits()`, `setRelation()`, `setPrimaryKey()`, `addField()` |
| `CollectionIterator` | `registerFilter()`, `clearFilters()` |
| `HydrationPlan` | `loadConverters()`, `removeConverter()` |
| `IdentityMapper` | `clear()` |
| `Converter\PgEntity` | `checkData()` |

```diff
 class User extends FlexibleEntity
 {
-    public function hydrate(array $fields): FlexibleEntityInterface
+    public function hydrate(array $fields): static
```

Callers are not affected: `static` is the type they already got.

### `Model::$structure` and `Model::$flexibleEntityClass` are not nullable

They are declared `protected RowStructure $structure` and `protected string $flexibleEntityClass` (with `class-string`), without a `null` default. A model sets them in its constructor, as generated models do, which is unchanged. `getStructure()` and `getFlexibleEntityClass()` still raise a `ModelException` when they were not set.

- A model redeclaring either property (`protected $structure;`, `protected ?string $flexibleEntityClass = null;`) must remove the redeclaration: PHP refuses a property whose type differs from the parent's.
- Code comparing them with `null` (`$this->structure === null`) must use `isset($this->structure)`: reading an uninitialized typed property raises an `Error`.

### Read-only properties

`Projection::$flexibleEntityClass`, `HydrationPlan::$projection`, `CollectionIterator::$projection` and `CollectionIterator::$hydrationPlan` are `readonly`: set by the constructor, never changed. A subclass assigning one of them afterwards gets an `Error`; reading them is unchanged.

### `FlexibleEntity` and `RowStructure` take string keys only

Their array access (`$entity['name']`, `$structure['name']`) is keyed by field name:

- `offsetExists()` returns `false` for a key that is not a string;
- `offsetGet()`, `offsetSet()` and `offsetUnset()` raise an `InvalidArgumentException` for such a key, and `RowStructure::offsetSet()` also for a type that is not a string.

They used to pass the key on, and PHP converted it or failed further on. `FlexibleEntity::has()` and `offsetExists()` return a `bool` even when a custom `hasXxx()` method returns another value.

`setXxx()` called without a value raises a `ModelException`, on a `FlexibleEntity` as on a `FlexibleContainer`, and so does `addXxx()` on a `FlexibleEntity` (a `FlexibleContainer` has no `addXxx()`). They used to store `null` with a PHP warning, and an `updateOne()` then wrote NULL. `FlexibleEntity::__call()` declares `string $method, array $arguments`, as `FlexibleContainer::__call()`.

### Other changes

- `HydrationPlan::getFieldType()` returns `?string`, as `Projection::getFieldType()` does: a field added to a projection without a type has none.
- `CollectionIterator::slice()` raises a `ModelException` for a field without a type, instead of a `TypeError`.

### Generics, for PHPStan users

`Model`, `CollectionIterator`, `HydrationPlan`, `Projection` and `PgEntity` declare the entity class they handle as a template type, `T of FlexibleEntityInterface`.

- `CollectionIterator`, `HydrationPlan` and `Projection` are covariant: a `CollectionIterator<User>` is a `CollectionIterator<FlexibleEntityInterface>`.
- `Projection`'s type defaults to `FlexibleEntityInterface`, so `Projection` without a type is accepted. The other classes need one where your code declares them (`Model<User>`, `CollectionIterator<User>`), or PHPStan reports `missingType.generics` at level 6 and above.

## 6. Escaped names

### `ModelLayer::sendNotify()` escapes the channel

The channel was written as is in `NOTIFY`, so a channel built from user data could run any SQL statement. It is now escaped as an identifier, as Foundation's `Observer` does in its `LISTEN`:

- A lower case channel (`sendNotify('orders')`) is sent as before.
- A channel with upper case letters keeps them: `sendNotify('Orders')` notifies `Orders`, which `$session->getObserver('Orders')` receives (it never did). A listener written by hand as `LISTEN Orders`, which PostgreSQL folds to `orders`, no longer receives it: write `LISTEN "Orders"`, or use a lower case channel.

### The alias of `updateWhere()` must be a plain identifier

`updateWhere()` writes `$alias` after `AS` and before the fields it returns. It was written as is, so an alias built from user data could change the query. It must now be a plain SQL identifier (a letter or `_`, then letters, digits, `_` or `$`), or an `InvalidArgumentException` is raised before any query is sent. A quoted alias (`'"MyAlias"'`) and an empty alias (`''`, which wrote invalid SQL) are refused: use a plain one, or `null` for none.

### Projection field names are quoted as PostgreSQL reads them

A field name holding a double quote (`a"b`), as an alias in `formatFieldsWithFieldAlias()` or in a `%:name:%` token, is written `"a""b"`. It was written `"a\"b"`, which PostgreSQL rejected, and a backslash was doubled. Plain names are written as before. Reading back a result column whose name holds a double quote still depends on Foundation.

### Generated code

The structure, model and entity generators write names and comments read from the database into PHP code. A quote or a backslash in a relation, column or primary key name, or `*/` in a table or column comment, could change the generated code. Names are now written as escaped PHP strings, and `*/` in comments as `*\/`.

A relation whose name does not give a valid PHP class name (`we'ird`, `my-table`, or a word PHP reserves such as `list`) raises a `GeneratorException` instead of generating invalid code. Give the class name with the `class_name` parameter, now read by the structure, model and entity generators: pass the same value to the three, as the generated model refers to the entity and structure classes by this name, and name the generated files after it so that an autoloader finds the classes. An empty `class_name` is ignored. A class name equal to a class the generated files import (`Model`, `ReadQueries`, `WriteQueries`, `RowStructure`, and for an entity the flexible container's class) raises a `GeneratorException` in the three generators: the generated code would declare a class twice or point at the imported one. The entity generator also raises one when the flexible container is missing or is not a class name: the generated entity did not parse.

A refused class name (not a valid PHP class name, a reserved word, or the name of an imported class) raises an `InvalidClassNameException`, which extends `GeneratorException`: an existing `catch (GeneratorException $e)` still catches it. Catch `InvalidClassNameException` to tell a relation that needs another `class_name` from the other generator errors (a `class_name` parameter that is not a string, an invalid flexible container, a file that cannot be written), which stay plain `GeneratorException`s.

Only the entity generator knows the flexible container, so only it refuses a class name equal to the container's short name (`FlexibleEntity` by default, for a relation `flexible_entity`): the structure and model generators accept it. A tool that generates the three files of a relation checks this name before running them, so that nothing is written.

The structure generator writes the relation as SQL the queries can use: a schema or relation name that needs quotes is quoted, as PostgreSQL's `quote_ident()` does it (`public."my-table"`, `public."Order"`, `"user".account`). It was written as is, and the model's queries failed on it. The model registers its entity converter under this relation and under the name PostgreSQL reports (`public.Order`), which other structures use as a field type.

## 7. Values coming from users

These behaviours are unchanged. They are listed here because they matter when a value comes from a request:

- The table alias given to `Projection::formatFields()`, `formatFieldsWithFieldAlias()`, `getFieldsWithTableAlias()` and `getFieldWithTableAlias()` is a SQL prefix written as is: it can be an alias, a qualified name or an expression such as `(result)`. Never build it from a user value.
- A condition given as a string to `findWhere()`, `countWhere()`, `existWhere()` or `deleteWhere()`, and the `$suffix` of `findAll()`, `findWhere()` and `paginateFindWhere()`, are SQL written as is. Put user values in the parameters (`$*` with the `$values` argument, or a `Where` built with them), never in the string.
- An empty condition matches every row: `deleteWhere(new Where())`, `deleteWhere('')` or `updateWhere(new Where(), …)` delete or update the whole table. Check that a condition built from user filters is not empty before such a call.
- `createAndSave()`, `createEntity()` and `hydrate()` take every field of the structure found in the array they are given: passing a request's data as is lets the user set any column (an `is_admin` flag, an owner id). Pass only the fields the user may set.
- Array access on an entity calls `get<Name>()` and `has<Name>()` for the given key: do not use a key from a request without checking it.

