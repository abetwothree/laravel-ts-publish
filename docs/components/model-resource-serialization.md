# Model resource serialization

Applications can keep one default serializer while publishing a separate `{Model}Resource` payload for each model.
Put `#[TsDefaultResource(DefaultModelResource::class)]` on a model, its base class, or its fallback-resource trait.
Trait declarations are discovered through nested traits and model inheritance, so adding the runtime trait is enough.
Explicit model declarations (nearest class first) override trait defaults. Otherwise, the nearest model's trait
defaults win; conflicting trait defaults require an explicit model declaration rather than depending on trait order.
This is publishing metadata:
the application still owns runtime resource selection and serialization.

The resource collector includes opted-in models from the configured model collector, subject to resource filters
using the model's class name. Explicit `UseResource` associations, including inherited ones, and conventional resource
classes remain authoritative. An excluded custom resource does not silently become a default payload.

Payloads live under the corresponding `Http/Resources` namespace, separate from model interfaces and their existing
enum-resolved `{Model}Resource` variants. A model outside a `Models` namespace uses a `Resources` child namespace.
The shared serializer must be an ordinary `JsonResource`, not a collection or JSON:API resource.

## Runtime attribute serialization

Use `AbeTwoThree\LaravelTsPublish\Concerns\SerializesModelAttributes` on an ordinary Laravel `JsonResource` to get
`resourceAttributes()` and its publishing contract together. No application-side attribute annotation is needed.
The concern owns selection, visibility, resource-local appends, scalar enum wrapping, and model validation.
Override `reservedResourceAttributes(): array` to reserve names for application-owned resource metadata.
Metadata generation, resource selection, relationship traversal, authorization, and redaction remain application-owned.

## Custom helper contracts

Annotate the application's existing helper implementations:

| Attribute | Promised output |
| --- | --- |
| `#[TsModelAttributes(only: 'only', except: 'except', append: 'append')]` | Visible stored attributes and model appends, plus selected accessors; scalar enums from casts or accessors become enum resource objects. |
| `#[TsModelRelationships(only: 'only', except: 'except')]` | Loaded canonical relationships, under Eloquent's serialized keys; every key is optional. |
| `#[TsModelRelationships(only: 'only', except: 'except', loadedOnly: false)]` | All selected canonical relationships; every selected key is required. |

Selectors name the helper's parameters, not fixed attribute lists. All are optional.
`resourceAttributes()` describes defaults; `append: ['status']` adds a computed accessor without changing model appends.
`only` is a strict selection supporting stored and computed attributes; it cannot be combined with nonempty `append`
or `except`. Exclusions win over appended attributes, and neither selection mode bypasses model visibility.
For example, `resourceAttributes(except: ['internal_note'])` keeps every visible attribute except `internal_note`;
`loadedRelationships($request, only: ['owner', 'comments'], except: ['comments'])` keeps only `owner`.
For relationships, `only` and `except` may be combined and `except` wins. Empty `only` stays empty.
Dynamic selections publish possible keys as optional; dynamic appends leave existing defaults required.
`wrapEnums: false` on `TsModelAttributes` uses normal
Eloquent attribute serialization instead of enum objects.

The attributes describe behavior; they do not add runtime helpers, load relationships, or change Eloquent visibility.
Applications using the package concern do not need to reimplement or annotate its attribute helper.
An all-relationships helper must itself guarantee its selected relationships are serialized.
Existing resource fields, metadata, casts and contextual overrides continue through normal resource analysis.

## Entry points

- [`ModelSerialization`](../../src/Ast/Resources/ModelSerialization.php) reads helper contracts without executing them.
- [`ModelResourceTypes`](../../src/Ast/Resources/ModelResourceTypes.php) identifies each model's serializer and payload namespace.
- [`ResourcesCollector`](../../src/Collectors/ResourcesCollector.php) discovers fallback payloads.
- [`ResourceTransformer`](../../src/Transformers/ResourceTransformer.php) analyzes the shared serializer with the concrete model.
