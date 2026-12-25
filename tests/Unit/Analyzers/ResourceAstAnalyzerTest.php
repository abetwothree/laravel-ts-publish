<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use AbeTwoThree\LaravelTsPublish\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Casts\GapModeLabelCast;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Middleware\GapModeShareMiddleware;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\AddressKindsOverwriteResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\AddressKindsReturnsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\AmbiguousMethodSpellingResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\AmbiguousModelCastResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\AmbiguousSpellingResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\AttributeReadsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\BranchedCastSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\BranchedMorphUnionResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ByReferenceReshapedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CastAliasedEnumResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CastMorphModelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CastMorphUnionResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CastOverModelCastResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CastTwoEnumResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CheckedResourceElvisResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ClassCastOverMethodCastResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectionOfWhenPayloadHelpersResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\DeclaredOverrideFilteredStatusesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\DeclaredOverrideFilteredUsersResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\DeclaredSameNamedEnumsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\DeclaredTupleHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\EnumCaseShapeHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\EnumWrapBesideSharedNameResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ExceptTwoStatusPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\FirstClassMapChainResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\GapFillBranchesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\GapFillParentResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\GapModeChildResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\GapModeKeysResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\GapModeLevelsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\GapModeModelReadsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\HelperOffsetReadsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\HostCastOverHelperCastResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonSerializableEnumCaseHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\KeptDeclaredTupleHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeWhenSameNamedUsersResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MethodCastAliasedEnumResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MethodCastMorphModelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MethodCastMorphUnionResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MethodCastNoImportResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MethodCastTwoEnumResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MissingThroughOperatorsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ModelCastReadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NamesakeHelperBodyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NamesakeHelperSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NamesakeInvoiceResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NestedSignatureTextKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NumericCastSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\OnlyTwoClassAccessorsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\OnlyTwoStatusPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\PostParentUnionResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\PostParentUnionVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\PregMatchFlagsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReceiverOnlySpreadDeclinesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReceiverOnlySpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\RedeclaredKeyModelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\RedeclaredKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\RepeatedArmWrapsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SameNamedWrapReturnsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ShortCircuitedCategoryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SignatureTextConstantKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SignatureTextKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SpellingsAcrossLocationsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SpreadBeforeMemberResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SpreadModelBeforeMemberResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\StackedAttributeDigestCollection;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\StackedUnnamedCollection;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\StackedUnwrappedCollection;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\TraitShapedChildCollection;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\TraitShapedCollection;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\TwoStatusPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\UnseenWritesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\UntypedReturnBesideSameNamedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\VariadicWalkResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WarehouseWrapOrObjectWrapResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\GapModeReadsPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\NamesakeInvoice;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\ReceiverAttributeBaseModel;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\DriverOverrideModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Metadata\GapModeMetadataProvider;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\FilteredSameNamedRows;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\GapModeHeldValue;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ValuesOfSameNamedLists;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\AppendedCustomImportResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\BranchedSpreadPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\DeclinedTopLevelSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\DocShapePostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapedKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\IndexSignatureConflictResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\Laravel13AttributesSummaryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\LiteralSpreadPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergeArrayMergeChildResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergeParameterShadowResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergeSpreadChildResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergeUnreadableDefaultResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergeVariableClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ModelArmAppendsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\NamedMergeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\NestedMethodModelSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\RawCrCastResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\RelationKeyCaseResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\RelationVisibilityResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ReturnedParentTagResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SamePatternDeclinedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ShippingAddressOrderResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SignatureCastSpellingResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\UnreadableReturnResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\UserOnlyRelationResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use AbeTwoThree\LaravelTsPublish\Writers\ResourceWriter;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use Workbench\Accounting\Http\Resources\InvoiceResource;
use Workbench\Accounting\Models\Invoice;
use Workbench\Accounting\Models\Payment;
use Workbench\App\Enums\OrderStatus;
use Workbench\App\Enums\PaymentMethod;
use Workbench\App\Enums\Priority;
use Workbench\App\Enums\Role;
use Workbench\App\Enums\Status;
use Workbench\App\Enums\Visibility;
use Workbench\App\Enums\WeekDays;
use Workbench\App\Events\DocblockShapedEvent;
use Workbench\App\Http\Resources\AddressResource;
use Workbench\App\Http\Resources\Admin\Store as AdminStore;
use Workbench\App\Http\Resources\Admin\StoreCollection as AdminStoreCollection;
use Workbench\App\Http\Resources\ApiPostResource;
use Workbench\App\Http\Resources\AttachmentCollection;
use Workbench\App\Http\Resources\AttachmentResource;
use Workbench\App\Http\Resources\BareFuncCallResource;
use Workbench\App\Http\Resources\BareMethodReturnResource;
use Workbench\App\Http\Resources\BodylessTeamResource;
use Workbench\App\Http\Resources\BooleanExprResource;
use Workbench\App\Http\Resources\BranchedInlineFqcnResource;
use Workbench\App\Http\Resources\BulletinArchiveResource;
use Workbench\App\Http\Resources\BulletinBoardResource;
use Workbench\App\Http\Resources\BulletinDigestSpreadResource;
use Workbench\App\Http\Resources\BulletinFeedResource;
use Workbench\App\Http\Resources\BulletinLoadedResource;
use Workbench\App\Http\Resources\BulletinOwnershipSpreadResource;
use Workbench\App\Http\Resources\BulletinResource;
use Workbench\App\Http\Resources\BulletinWrappedResource;
use Workbench\App\Http\Resources\CaseSpreadResource;
use Workbench\App\Http\Resources\CategoryLineageResource;
use Workbench\App\Http\Resources\CategoryResource;
use Workbench\App\Http\Resources\ChildSharedResource;
use Workbench\App\Http\Resources\ClassConstantResource;
use Workbench\App\Http\Resources\ClosureControlFlowResource;
use Workbench\App\Http\Resources\ClosureParamShadowResource;
use Workbench\App\Http\Resources\ClosureUnionMetadataResource;
use Workbench\App\Http\Resources\CoalesceChannelResource;
use Workbench\App\Http\Resources\CommentRelationFiltersResource;
use Workbench\App\Http\Resources\CommentResource;
use Workbench\App\Http\Resources\CommonResource;
use Workbench\App\Http\Resources\ConditionalDefaultsResource;
use Workbench\App\Http\Resources\ConditionalParamArrayResource;
use Workbench\App\Http\Resources\ConditionalParamEnumResource;
use Workbench\App\Http\Resources\ConditionalParamFullClosureResource;
use Workbench\App\Http\Resources\ConditionalParamMappedResource;
use Workbench\App\Http\Resources\ConditionalParamPrimitiveResource;
use Workbench\App\Http\Resources\ControlFlowReturnResource;
use Workbench\App\Http\Resources\CustomImportChannelResource;
use Workbench\App\Http\Resources\DelegatingResource;
use Workbench\App\Http\Resources\DelegatingWithMixinResource;
use Workbench\App\Http\Resources\DuplicateKeyCastResource;
use Workbench\App\Http\Resources\EmptyResource;
use Workbench\App\Http\Resources\EmptyWithMixinResource;
use Workbench\App\Http\Resources\EnumCollectionResource;
use Workbench\App\Http\Resources\EnumNullFirstResource;
use Workbench\App\Http\Resources\EnumWraps\BranchedSameNamedWrapsResource;
use Workbench\App\Http\Resources\EnumWraps\DeclaredWrapRowsResource;
use Workbench\App\Http\Resources\EnumWraps\FilteredSameNamedListsResource;
use Workbench\App\Http\Resources\EnumWraps\KeyedSameNamedMapsResource;
use Workbench\App\Http\Resources\EnumWraps\NestedWrapsResource;
use Workbench\App\Http\Resources\EnumWraps\RowsBesideWrapsResource;
use Workbench\App\Http\Resources\EnumWraps\SameNamedWrapsResource;
use Workbench\App\Http\Resources\EnumWraps\WalkedWrapResource;
use Workbench\App\Http\Resources\EnumWraps\WrapBesideReadResource;
use Workbench\App\Http\Resources\EnumWraps\WrapHelpersResource;
use Workbench\App\Http\Resources\EventLogResource;
use Workbench\App\Http\Resources\ExtendedAddressResource;
use Workbench\App\Http\Resources\FluentSelfResource;
use Workbench\App\Http\Resources\GuardClauseClosureResource;
use Workbench\App\Http\Resources\GuardedCollectionSpreadResource;
use Workbench\App\Http\Resources\HandoverDefaultsResource;
use Workbench\App\Http\Resources\HandoverDigestCollection;
use Workbench\App\Http\Resources\HandoverListResource;
use Workbench\App\Http\Resources\HandoverRosterCollection;
use Workbench\App\Http\Resources\HandoverRosterResource;
use Workbench\App\Http\Resources\HandoverSummaryResource;
use Workbench\App\Http\Resources\HandoverUnionResource;
use Workbench\App\Http\Resources\HelperCallResource;
use Workbench\App\Http\Resources\InlineArrayFqcnResource;
use Workbench\App\Http\Resources\Ledger;
use Workbench\App\Http\Resources\LedgerCollection;
use Workbench\App\Http\Resources\LedgerResource;
use Workbench\App\Http\Resources\LocalVarByReferenceResource;
use Workbench\App\Http\Resources\LocalVarGuardClauseResource;
use Workbench\App\Http\Resources\LocalVarReassignResource;
use Workbench\App\Http\Resources\LocalVarRecursionResource;
use Workbench\App\Http\Resources\LocalVarResource;
use Workbench\App\Http\Resources\LocalVarSpreadResource;
use Workbench\App\Http\Resources\LoopReturnResource;
use Workbench\App\Http\Resources\MapRelationFilterResource;
use Workbench\App\Http\Resources\MediaTypeInstanceOfResource;
use Workbench\App\Http\Resources\MediaTypePositiveInstanceOfResource;
use Workbench\App\Http\Resources\MediaTypeResource;
use Workbench\App\Http\Resources\MediaTypeUnknownResource;
use Workbench\App\Http\Resources\MerchantResource;
use Workbench\App\Http\Resources\MergeClosureResource;
use Workbench\App\Http\Resources\MergeDefaultResource;
use Workbench\App\Http\Resources\MergeMultiBranchClosureResource;
use Workbench\App\Http\Resources\MiscCollection;
use Workbench\App\Http\Resources\ModelWrappedPropResource;
use Workbench\App\Http\Resources\MutuallyRecursiveSpreadResource;
use Workbench\App\Http\Resources\NestedResourceSpreadResource;
use Workbench\App\Http\Resources\NonArrayReturnResource;
use Workbench\App\Http\Resources\NonThisReceiverSpreadResource;
use Workbench\App\Http\Resources\OnlyValueResource;
use Workbench\App\Http\Resources\OrderClosureResource;
use Workbench\App\Http\Resources\OrderCollection;
use Workbench\App\Http\Resources\OrderCountsResource;
use Workbench\App\Http\Resources\OrderDetailResource;
use Workbench\App\Http\Resources\OrderExceptResource;
use Workbench\App\Http\Resources\OrderFilterEdgeResource;
use Workbench\App\Http\Resources\OrderItemResource;
use Workbench\App\Http\Resources\OrderOnlyResource;
use Workbench\App\Http\Resources\OrderResource;
use Workbench\App\Http\Resources\OrderSummaryResource;
use Workbench\App\Http\Resources\PermissionsSpreadResource;
use Workbench\App\Http\Resources\PostAttachmentFilterResource;
use Workbench\App\Http\Resources\PostCollection;
use Workbench\App\Http\Resources\PostEnumCaseResource;
use Workbench\App\Http\Resources\PostFlatCollection;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Http\Resources\PostUnwrappedCollection;
use Workbench\App\Http\Resources\PreserveKeysCollection;
use Workbench\App\Http\Resources\PreserveKeysPropertyCollection;
use Workbench\App\Http\Resources\ProductResource;
use Workbench\App\Http\Resources\ProfileResource;
use Workbench\App\Http\Resources\ProfileSummaryResource;
use Workbench\App\Http\Resources\ProxyFilterDirectResource;
use Workbench\App\Http\Resources\ProxyFilterWrappedResource;
use Workbench\App\Http\Resources\QuirkyResource;
use Workbench\App\Http\Resources\ReflectedMethodChannelResource;
use Workbench\App\Http\Resources\Registrar as BareRegistrarResource;
use Workbench\App\Http\Resources\RegistrarGroupCollection;
use Workbench\App\Http\Resources\RegistrarResource;
use Workbench\App\Http\Resources\RelationChainResource;
use Workbench\App\Http\Resources\ReleaseColumnsResource;
use Workbench\App\Http\Resources\ResourceWrappedEnumResource;
use Workbench\App\Http\Resources\SamePatternKeysResource;
use Workbench\App\Http\Resources\ShadowedClosureParamResource;
use Workbench\App\Http\Resources\SpreadJsonBaseResource;
use Workbench\App\Http\Resources\SpreadWithClosureResource;
use Workbench\App\Http\Resources\SpreadWithGuardClauseClosureResource;
use Workbench\App\Http\Resources\SpreadWithGuardDoubleClosureReturnResource;
use Workbench\App\Http\Resources\StaticCallResource;
use Workbench\App\Http\Resources\SupplierCollection;
use Workbench\App\Http\Resources\SupplierResource;
use Workbench\App\Http\Resources\SupplierSummaryCollection;
use Workbench\App\Http\Resources\SupplierSummaryResource;
use Workbench\App\Http\Resources\TagResource;
use Workbench\App\Http\Resources\TeamMemberResource;
use Workbench\App\Http\Resources\TeamResource;
use Workbench\App\Http\Resources\TernaryResource;
use Workbench\App\Http\Resources\ToArrayCastsResource;
use Workbench\App\Http\Resources\TrackingEventResource as AppTrackingEventResource;
use Workbench\App\Http\Resources\TraitSpreadCoverageResource;
use Workbench\App\Http\Resources\UnitEnumResource;
use Workbench\App\Http\Resources\UserCollection;
use Workbench\App\Http\Resources\UserExceptResource;
use Workbench\App\Http\Resources\UserOnlyHiddenResource;
use Workbench\App\Http\Resources\UserResource;
use Workbench\App\Http\Resources\VarReturnSpreadResource;
use Workbench\App\Http\Resources\WarehouseResource;
use Workbench\App\Http\Resources\WarehouseReviewAppendedResource;
use Workbench\App\Http\Resources\WarehouseReviewHasResource;
use Workbench\App\Http\Resources\WarehouseSettingsResource;
use Workbench\App\Models\Address;
use Workbench\App\Models\Admin\Store as AdminStoreModel;
use Workbench\App\Models\Category;
use Workbench\App\Models\Comment;
use Workbench\App\Models\Handover;
use Workbench\App\Models\Image;
use Workbench\App\Models\Merchant;
use Workbench\App\Models\Order;
use Workbench\App\Models\OrderItem;
use Workbench\App\Models\Post;
use Workbench\App\Models\Product;
use Workbench\App\Models\Profile;
use Workbench\App\Models\Release;
use Workbench\App\Models\Supplier;
use Workbench\App\Models\Tag;
use Workbench\App\Models\Team;
use Workbench\App\Models\User;
use Workbench\App\Models\UuidPost;
use Workbench\App\Models\Warehouse;
use Workbench\Blog\Enums\ArticleStatus;
use Workbench\Blog\Enums\ContentType;
use Workbench\Blog\Http\Resources\ApiArticleResource;
use Workbench\Blog\Http\Resources\ReactionResource;
use Workbench\Blog\Models\Article;
use Workbench\Blog\Models\Reaction;
use Workbench\Crm\Enums\Status as CrmStatus;
use Workbench\Crm\Http\Resources\DealResource;
use Workbench\Crm\Http\Resources\UserResource as CrmUserResource;
use Workbench\Crm\Models\Deal;
use Workbench\Crm\Models\User as CrmUser;
use Workbench\Shipping\Http\Resources\ShipmentResource;
use Workbench\Shipping\Http\Resources\TrackingEventResource;
use Workbench\Shipping\Models\Shipment;
use Workbench\Shipping\Models\TrackingEvent;

describe('ResourceAstAnalyzer with PostResource', function () {
    test('extracts properties from toArray return array', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('id', 'title', 'content', 'status', 'status_new', 'visibility', 'visibility_new', 'priority', 'priority_new');
    });

    test('identifies EnumResource::make calls', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $types = array_column($analysis->properties, 'type', 'name');

        expect(array_intersect_key($types, array_flip(['status', 'status_new', 'visibility', 'visibility_new', 'priority', 'priority_new'])))
            ->toBe([
                'status' => 'AsEnum<typeof Status>',
                'status_new' => 'AsEnum<typeof Status>',
                'visibility' => 'AsEnum<typeof Visibility> | null',
                'visibility_new' => 'AsEnum<typeof Visibility> | null',
                'priority' => 'AsEnum<typeof Priority> | null',
                'priority_new' => 'AsEnum<typeof Priority> | null',
            ])
            ->and($analysis->wrapConstFqcns('status'))->toBe([Status::class])
            ->and($analysis->wrapConstFqcns('priority_new'))->toBe([Priority::class]);
    });

    test('hasMany relation with only() produces array type with [] suffix', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $comments = collect($analysis->properties)->firstWhere('name', 'comments');

        expect($comments)->not->toBeNull()
            ->and($comments['type'])->toEndWith('[]');
    });

    test('hasMany relation with only() keeps the relation read and its model channel, not an inline shape of the keys', function () {
        // Eloquent\Collection::only('id', 'content', 'user') matches the strings against primary keys, keeping models.
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $comments = collect($analysis->properties)->firstWhere('name', 'comments');

        expect($comments['type'])->toBe('Comment[]')
            ->and($analysis->modelFqcns['comments'] ?? null)->toBe(Comment::class);
    });

    // cast, mixin method, and resolve() expressions ————————————

    test('(bool) cast resolves to boolean', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'published');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('boolean')
            ->and($prop['optional'])->toBeFalse();
    });

    test('(int) cast inside arithmetic expression resolves to number', function () {
        // `(int) round(...) / 2` — cast binds tighter than /, outer node is BinaryOp\Div
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'rating_display');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('number')
            ->and($prop['optional'])->toBeFalse();
    });

    test('(string) cast resolves to string', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'word_count');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeFalse();
    });

    test('(array) cast of an inline array literal preserves its shape', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'heading_content');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ title: string; summary: string }')
            ->and($prop['optional'])->toBeFalse();
    });

    test('@mixin method with return type — publishable resolves to boolean', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'publishable');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('boolean')
            ->and($prop['optional'])->toBeFalse();
    });

    test('@mixin method via $this->resource — comments_count resolves to number', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'comments_count');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('number')
            ->and($prop['optional'])->toBeFalse();
    });

    test('@mixin method with docblock only — is_featured resolves to boolean', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'is_featured');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('boolean')
            ->and($prop['optional'])->toBeFalse();
    });

    test('nullsafe relation method in whenLoaded closure — category_is_first resolves to boolean|null', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'category_is_first');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('boolean | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('nullsafe relation method via $this->resource in whenLoaded closure — category_is_active resolves to boolean|null', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'category_is_active');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('boolean | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('resource collection with ->resolve() — comments_resolved resolves to CommentResource[]', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'comments_resolved');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CommentResource[]')
            ->and($prop['optional'])->toBeTrue();
    });

    // static method call expressions ———————————————————————————————

    test('$this::staticMethod() resolves return type — post_class_name', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'post_class_name');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeFalse();
    });

    test('$this->resource::staticMethod() resolves return type — post_table_name', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'post_table_name');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeFalse();
    });

    test('relation::staticMethod() in whenLoaded closure resolves return type — category_class_name', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'category_class_name');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('resource->relation::staticMethod() in whenLoaded closure resolves return type — category_table_name', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'category_table_name');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with UserResource', function () {
    test('identifies nested resource collection', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        expect($analysis->nestedResources)->toHaveKey('posts');
    });

    test('resolves whenLoaded bare relation as model FQCN', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        expect($analysis->modelFqcns)->toHaveKey('profile');
    });

    test('marks whenHas as optional', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $phone = collect($analysis->properties)->firstWhere('name', 'phone');

        expect($phone['optional'])->toBeTrue();
    });

    test('marks whenNotNull as optional', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $avatar = collect($analysis->properties)->firstWhere('name', 'avatar');

        expect($avatar['optional'])->toBeTrue();
    });

    test('marks whenCounted as optional number', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $postsCount = collect($analysis->properties)->firstWhere('name', 'posts_count');

        expect($postsCount['type'])->toBe('number')
            ->and($postsCount['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with OrderResource', function () {
    test('resolves mergeWhen properties as optional', function () {
        $reflection = new ReflectionClass(OrderResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Order::class);
        $analysis = $analyzer->analyze();

        $shippedAt = collect($analysis->properties)->firstWhere('name', 'shipped_at');
        $deliveredAt = collect($analysis->properties)->firstWhere('name', 'delivered_at');

        expect($shippedAt['optional'])->toBeTrue()
            ->and($deliveredAt['optional'])->toBeTrue();
    });

    test('marks whenAggregated as an optional nullable number', function () {
        $reflection = new ReflectionClass(OrderResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Order::class);
        $analysis = $analyzer->analyze();

        $totalAvg = collect($analysis->properties)->firstWhere('name', 'total_avg');

        expect($totalAvg['type'])->toBe('number | null')
            ->and($totalAvg['optional'])->toBeTrue();
    });

    test('marks when() as optional', function () {
        $reflection = new ReflectionClass(OrderResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Order::class);
        $analysis = $analyzer->analyze();

        $paidAt = collect($analysis->properties)->firstWhere('name', 'paid_at');

        expect($paidAt['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with CommentResource', function () {
    test('resolves nested resource make with conditional argument', function () {
        $reflection = new ReflectionClass(CommentResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Comment::class);
        $analysis = $analyzer->analyze();

        expect($analysis->nestedResources)->toHaveKey('author')
            ->and($analysis->nestedResources)->toHaveKey('post');

        $author = collect($analysis->properties)->firstWhere('name', 'author');
        $post = collect($analysis->properties)->firstWhere('name', 'post');

        expect($author['optional'])->toBeTrue()
            ->and($post['optional'])->toBeTrue();
    });

    test('resolves new Resource() instantiation as nested resource', function () {
        $reflection = new ReflectionClass(CommentResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Comment::class);
        $analysis = $analyzer->analyze();

        $authorNew = collect($analysis->properties)->firstWhere('name', 'author_new');
        $postNew = collect($analysis->properties)->firstWhere('name', 'post_new');

        expect($authorNew)->not->toBeNull()
            ->and($authorNew['type'])->toBe('UserResource')
            ->and($authorNew['optional'])->toBeTrue()
            ->and($postNew)->not->toBeNull()
            ->and($postNew['type'])->toBe('PostResource')
            ->and($postNew['optional'])->toBeTrue();
    });

    test('tracks new Resource() FQCNs in nestedResources', function () {
        $reflection = new ReflectionClass(CommentResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Comment::class);
        $analysis = $analyzer->analyze();

        expect($analysis->nestedResources)->toHaveKey('author_new')
            ->and($analysis->nestedResources['author_new'])->toBe(UserResource::class)
            ->and($analysis->nestedResources)->toHaveKey('post_new')
            ->and($analysis->nestedResources['post_new'])->toBe(PostResource::class);
    });

    test('resolves non-conditional new Resource() as non-optional', function () {
        $reflection = new ReflectionClass(CommentResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Comment::class);
        $analysis = $analyzer->analyze();

        $postDirect = collect($analysis->properties)->firstWhere('name', 'post_direct');

        expect($postDirect)->not->toBeNull()
            ->and($postDirect['type'])->toBe('PostResource')
            ->and($postDirect['optional'])->toBeFalse()
            ->and($analysis->nestedResources)->toHaveKey('post_direct')
            ->and($analysis->nestedResources['post_direct'])->toBe(PostResource::class);
    });
});

describe('ResourceAstAnalyzer with TeamMemberResource', function () {
    test('marks whenPivotLoaded as optional unknown', function () {
        $reflection = new ReflectionClass(TeamMemberResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $teamRole = collect($analysis->properties)->firstWhere('name', 'team_role');
        $joinedAt = collect($analysis->properties)->firstWhere('name', 'joined_at');

        expect($teamRole['type'])->toBe('unknown')
            ->and($teamRole['optional'])->toBeTrue()
            ->and($joinedAt['type'])->toBe('unknown')
            ->and($joinedAt['optional'])->toBeTrue();
    });

    test('marks whenPivotLoadedAs as optional unknown', function () {
        $reflection = new ReflectionClass(TeamMemberResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $subscriptionRole = collect($analysis->properties)->firstWhere('name', 'subscription_role');

        expect($subscriptionRole['type'])->toBe('unknown')
            ->and($subscriptionRole['optional'])->toBeTrue();
    });

    test('resolves whenHas as optional', function () {
        $reflection = new ReflectionClass(TeamMemberResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $role = collect($analysis->properties)->firstWhere('name', 'role');
        $membershipLevel = collect($analysis->properties)->firstWhere('name', 'membership_level');

        expect($role['optional'])->toBeTrue()
            ->and($membershipLevel['optional'])->toBeTrue();
    });

    // whenHas() now returns from its value argument before it can tag the enum channel itself, so the
    // channel has to arrive inside the engine's own result instead. A value closure on an enum column
    // is the shape that proves it survives that reroute, import included.
    test('resolves whenHas with a value closure on an enum column through the direct enum channel', function () {
        $reflection = new ReflectionClass(TeamMemberResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $roleViaValue = collect($analysis->properties)->firstWhere('name', 'role_via_value');

        expect($roleViaValue['type'])->toBe('RoleType | null')
            ->and($roleViaValue['optional'])->toBeTrue()
            ->and($analysis->directEnumFqcns)->toHaveKey('role_via_value')
            ->and($analysis->directEnumFqcns['role_via_value'])->toBe(Role::class);
    });
});

describe('ResourceAstAnalyzer with TeamResource', function () {
    test('resolves Resource::make with whenLoaded conditional argument', function () {
        $reflection = new ReflectionClass(TeamResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Team::class);
        $analysis = $analyzer->analyze();

        $owner = collect($analysis->properties)->firstWhere('name', 'owner');

        expect($owner['type'])->toBe('UserResource')
            ->and($owner['optional'])->toBeTrue()
            ->and($analysis->nestedResources)->toHaveKey('owner');
    });

    test('resolves Resource::collection with whenLoaded conditional argument', function () {
        $reflection = new ReflectionClass(TeamResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Team::class);
        $analysis = $analyzer->analyze();

        $members = collect($analysis->properties)->firstWhere('name', 'members');

        expect($members['type'])->toBe('TeamMemberResource[]')
            ->and($members['optional'])->toBeTrue()
            ->and($analysis->nestedResources)->toHaveKey('members');
    });

    test('resolves mergeWhen with array properties', function () {
        $reflection = new ReflectionClass(TeamResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Team::class);
        $analysis = $analyzer->analyze();

        $settings = collect($analysis->properties)->firstWhere('name', 'settings');

        expect($settings)->not->toBeNull()
            ->and($settings['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with a body-less subclass', function () {
    test('a resource with no toArray() of its own inherits the nearest ancestor that has one', function () {
        $analysis = (new ResourceAstAnalyzer(
            new ReflectionClass(BodylessTeamResource::class),
            Team::class,
        ))->analyze();

        // `created_at` pins the shape as the ancestor's toArray(), not the model-delegated column set,
        // which yields `id`/`name` too and would leave this test vacuous.
        expect(array_column($analysis->properties, 'name'))->toContain('id', 'name')
            ->not->toContain('created_at');
    });

    test('the inherited shape carries the ancestor nested resources, not just scalar columns', function () {
        $analysis = (new ResourceAstAnalyzer(
            new ReflectionClass(BodylessTeamResource::class),
            Team::class,
        ))->analyze();

        $members = collect($analysis->properties)->firstWhere('name', 'members');

        expect($members['type'])->toBe('TeamMemberResource[]')
            ->and($analysis->nestedResources)->toHaveKey('owner');
    });

    // Outcome guard only: with no model passed the inherited analysis is already empty, so returning it or
    // falling through both give []. The `properties !== []` conjunct is pinned by the body-less *collection*
    // fixtures that need the fall-through to reach buildCollectionDelegatedAnalysis(); dropping it fails 9.
    test('an ancestor chain with no toArray() anywhere stays empty rather than borrowing a shape', function () {
        $analysis = (new ResourceAstAnalyzer(new ReflectionClass(ChildSharedResource::class)))->analyze();

        expect($analysis->properties)->toBe([]);
    });
});

describe('ResourceAstAnalyzer with RelationChainResource (relation-rooted collection chains)', function () {
    beforeEach(function () {
        $this->analysis = (new ResourceAstAnalyzer(new ReflectionClass(RelationChainResource::class), Team::class))
            ->analyze();
        $this->props = collect($this->analysis->properties)->keyBy('name');
    });

    test('identity-only chain preserves the relation element type', function () {
        expect($this->props['first_members']['type'])->toBe('User[]')
            ->and($this->props['first_members']['optional'])->toBeFalse()
            ->and($this->analysis->modelFqcns)->toHaveKey('first_members')
            ->and($this->analysis->modelFqcns['first_members'])->toBe(User::class);
    });

    test('map() closure with an inline array body produces an inline object array', function () {
        expect($this->props['member_cards']['type'])->toBe('{ id: number; name: string }[]')
            ->and($this->props['member_cards']['optional'])->toBeFalse();
    });

    test('map() closure body embeds both an enum-cast column and a model-backed property, and both propagate', function () {
        // role is a nullable column, but its `| null` sits inside the braces, so the list takes no parentheses.
        expect($this->props['member_profiles']['type'])->toBe('{ id: number; role: RoleType | null; owner: User }[]')
            ->and($this->analysis->inlineEnumFqcns)->toHaveKey('member_profiles')
            ->and($this->analysis->inlineEnumFqcns['member_profiles'])->toContain(Role::class)
            ->and($this->analysis->inlineModelFqcns)->toHaveKey('member_profiles')
            ->and($this->analysis->inlineModelFqcns['member_profiles'])->toContain(User::class);
    });

    test('->map->only() reached directly off the relation resolves the HigherOrderCollectionProxy', function () {
        // A `|` nested inside the braces leaves the list unparenthesized, as member_profiles above.
        expect($this->props['member_map_only']['type'])->toBe('{ id: number; role: RoleType | null }[]')
            ->and($this->props['member_map_only']['optional'])->toBeFalse()
            ->and($this->analysis->inlineEnumFqcns)->toHaveKey('member_map_only')
            ->and($this->analysis->inlineEnumFqcns['member_map_only'])->toContain(Role::class);
    });

    test('pluck() after the relation root resolves to the column type, array-wrapped', function () {
        expect($this->props['member_emails']['type'])->toBe('string[]')
            ->and($this->props['member_emails']['optional'])->toBeFalse();
    });

    // TypeScript parses 'RoleType | null[]' as RoleType | (null[]), so the union must be parenthesized.
    test('pluck() on a nullable column parenthesizes the union before the array suffix', function () {
        expect($this->props['member_roles']['type'])->toBe('(RoleType | null)[]')
            ->and($this->props['member_roles']['optional'])->toBeFalse();
    });

    // The kept Collection serializes each wrap, so a null role sends the `[]` resolve() returns.
    test('map() body that is entirely EnumResource::make() stays an array of the wrap', function () {
        expect($this->props['member_role_resources']['type'])->toBe('(AsEnum<typeof Role> | never[])[]')
            ->and($this->props['member_role_resources']['optional'])->toBeFalse()
            ->and($this->analysis->wrapConstFqcns('member_role_resources'))->toBe([Role::class])
            ->and($this->analysis->directEnumFqcns)->not->toHaveKey('member_role_resources');
    });

    // filter() clears sequential keys, so the map body ends up keyedObjectArm()-wrapped, the wrap in both arms, each
    // its own `typeof` token on the const queue.
    test('filter() before an EnumResource::make() map body spells the wrap in both arms', function () {
        expect($this->props['member_role_resources_filtered']['type'])
            ->toBe('(AsEnum<typeof Role> | never[])[] | Record<string, (AsEnum<typeof Role> | never[])>')
            ->and($this->analysis->wrapConstFqcns('member_role_resources_filtered'))->toBe([Role::class, Role::class])
            ->and($this->analysis->directEnumFqcns)->not->toHaveKey('member_role_resources_filtered');
    });

    // Same keyed-Record shape, nested inside an inline array this time, matching member_role_resources_filtered above,
    // whose PHP shape is identical.
    test('an EnumResource-wrapped enum inside an inline array literal spells the wrap in both arms', function () {
        expect($this->props['wrapped_filtered']['type'])
            ->toBe('{ roles: (AsEnum<typeof Role> | never[])[] | Record<string, (AsEnum<typeof Role> | never[])> }');
    });

    // A string ('strtoupper') or array ([$this, 'method']) callable is called with each member, as a closure is.
    test('map() with a string or array callable types what the callable returns', function () {
        expect($this->props['member_names_upper']['type'])->toBe('string[]')
            ->and($this->props['member_formatted']['type'])->toBe('string[]');
    });

    // PHP-Parser's CallLike::getArgs() asserts !isFirstClassCallable(), so under zend.assertions=1
    // it throws AssertionError instead of returning []; `->map(...)` must be detected before that.
    // The Closure it builds is sent as the `{}` json_encode() writes for an object with no public property.
    test('map()/pluck() as a first-class callable publishes the Closure it builds instead of throwing', function () {
        expect($this->props['member_mapped_fcc']['type'])->toBe('Record<string, never>')
            ->and($this->props['member_plucked_fcc']['type'])->toBe('Record<string, never>')
            ->and(publishedResourceKeyTypes(FirstClassMapChainResource::class, Team::class))
            ->toBe(['mapped' => 'unknown', 'plucked' => 'unknown']);
    });

    test('first() as the outermost op yields the element type or null', function () {
        expect($this->props['first_member']['type'])->toBe('User | null')
            ->and($this->props['first_member']['optional'])->toBeFalse();
    });

    // load()/loadMissing() are identity ops: they don't break sequential keys, and don't block
    // the first()/last() terminal recognition that walks past them.
    test('load() is an identity op that preserves sequential keys and the first() terminal', function () {
        expect($this->props['members_after_load']['type'])->toBe('User[]')
            ->and($this->props['first_member_after_load']['type'])->toBe('User | null');
    });

    // A Collection whose keys are gapped or reordered json_encodes to an object, not an array.
    test('a key-preserving chain with no values() carries the object arm', function () {
        expect($this->props['members_sorted']['type'])->toBe('User[] | Record<string, User>')
            ->and($this->props['members_filtered_cards']['type'])
            ->toBe('{ id: number }[] | Record<string, { id: number }>')
            ->and($this->props['members_tail']['type'])->toBe('User[] | Record<string, User>')
            ->and($this->props['members_sliced_emails']['type'])->toBe('string[] | Record<string, string>')
            ->and($this->props['members_keyed_by_id']['type'])->toBe('string[] | Record<string, string>');
    });

    test('values() at the end of a key-preserving chain restores the plain array type', function () {
        expect($this->props['members_skipped']['type'])->toBe('User[]')
            ->and($this->analysis->modelFqcns['members_skipped'])->toBe(User::class);
    });
});

describe('ResourceAstAnalyzer with EnumCollectionResource (EnumResource::collection() shapes)', function () {
    beforeEach(function () {
        $this->analysis = (new ResourceAstAnalyzer(new ReflectionClass(EnumCollectionResource::class), Team::class))
            ->analyze();
        $this->props = collect($this->analysis->properties)->keyBy('name');
    });

    test('accessor-backed list<Enum> spells a list of the wrap', function () {
        expect($this->props['status_history']['type'])->toBe('AsEnum<typeof Status>[]')
            ->and($this->analysis->wrapConstFqcns('status_history'))->toBe([Status::class])
            ->and($this->analysis->directEnumFqcns)->not->toHaveKey('status_history');
    });

    test('AsEnumCollection cast spells a nullable list of the wrap', function () {
        expect($this->props['week_days']['type'])->toBe('AsEnum<typeof WeekDays>[] | null')
            ->and($this->analysis->wrapConstFqcns('week_days'))->toBe([WeekDays::class]);
    });

    test('EnumResource::collection() inside an inline array keeps its [] suffix', function () {
        expect($this->props['wrapped_week_days']['type'])
            ->toBe('{ week_days: AsEnum<typeof WeekDays>[] | null }');
    });

    // An EnumResource::make()/::collection() value is the one shape whenHas() declines to type from
    // (isEnumResourceWrapCall()): the attribute goes on supplying type and array-ness, spelled as the wrap.
    test('first-class callable inside whenHas() spells the attribute as its wrap', function () {
        expect($this->props['week_days_when_has']['type'])->toBe('AsEnum<typeof WeekDays>[] | null')
            ->and($this->analysis->wrapConstFqcns('week_days_when_has'))->toBe([WeekDays::class])
            ->and($this->analysis->directEnumFqcns)->not->toHaveKey('week_days_when_has');
    });

    // whenAppended() applies the identical check, for an ordinary (non-FCC) EnumResource::collection()
    // value — whenAppended() never forwards the attribute value to a Closure, so only this eagerly-
    // evaluated form is realistically reachable there.
    test('EnumResource::collection() value inside whenAppended() spells the attribute as its wrap', function () {
        expect($this->props['status_history_when_appended']['type'])->toBe('AsEnum<typeof Status>[]')
            ->and($this->analysis->wrapConstFqcns('status_history_when_appended'))->toBe([Status::class])
            ->and($this->analysis->directEnumFqcns)->not->toHaveKey('status_history_when_appended');
    });

    // An explicit default arm unions in a 'string' type beside the wrap.
    test('whenHas() with an explicit default keeps the wrap and the full union', function () {
        expect($this->props['week_days_when_has_default']['type'])
            ->toBe('AsEnum<typeof WeekDays>[] | string | null')
            ->and($this->props['week_days_when_has_default']['optional'])->toBeFalse()
            ->and($this->analysis->wrapConstFqcns('week_days_when_has_default'))->toBe([WeekDays::class])
            ->and($this->analysis->directEnumFqcns)->not->toHaveKey('week_days_when_has_default');
    });

    // $variable->map() (not $this->relation->map()) with a body entirely EnumResource::make(...)
    // stays an array of the wrap, the same contract as the relation-chain case.
    test('local variable ->map() with an EnumResource::make() body stays an array of the wrap', function () {
        expect($this->props['members_via_var']['type'])->toBe('(AsEnum<typeof Role> | never[])[]')
            ->and($this->analysis->wrapConstFqcns('members_via_var'))->toBe([Role::class]);
    });

    // A bare (unwrapped) enum read nested inside an inline array registers in inlineEnumFqcns, apart from the
    // directEnumFqcns entry of a key that reads it at the top.
    test('a bare enum read nested inside an inline array registers in inlineEnumFqcns', function () {
        expect($this->props['member_role_snapshot']['type'])->toBe('{ role: RoleType | null }[]')
            ->and($this->analysis->inlineEnumFqcns)->toHaveKey('member_role_snapshot')
            ->and($this->analysis->inlineEnumFqcns['member_role_snapshot'])->toContain(Role::class);
    });

    // A mixed ternary nested in an inline array whose arms differ in shape (an array-forcing
    // EnumResource::collection() wrap vs a scalar direct read): both members stay visible in the
    // merged union, so only the array-shaped one substitutes — the scalar arm is deliberately left bare.
    test('mixed ternary nested in an inline array: a collection-wrapped arm and a scalar direct arm substitute independently', function () {
        expect($this->props['wrapped_status_fallback']['type'])
            ->toBe('{ status: AsEnum<typeof Status>[] | StatusType }');
    });
});

describe('ResourceAstAnalyzer with ProductResource', function () {
    test('resolves multiple mergeWhen blocks', function () {
        $reflection = new ReflectionClass(ProductResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Product::class);
        $analysis = $analyzer->analyze();

        $weight = collect($analysis->properties)->firstWhere('name', 'weight');
        $metadata = collect($analysis->properties)->firstWhere('name', 'metadata');

        expect($weight['optional'])->toBeTrue()
            ->and($metadata['optional'])->toBeTrue();
    });

    test('resolves multiple whenAggregated calls', function () {
        $reflection = new ReflectionClass(ProductResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Product::class);
        $analysis = $analyzer->analyze();

        $totalSold = collect($analysis->properties)->firstWhere('name', 'total_sold');
        $minPrice = collect($analysis->properties)->firstWhere('name', 'min_unit_price');
        $maxPrice = collect($analysis->properties)->firstWhere('name', 'max_unit_price');

        expect($totalSold['type'])->toBe('number | null')
            ->and($minPrice['type'])->toBe('number | null')
            ->and($maxPrice['type'])->toBe('number | null');
    });

    // The driver is read from the resource's model, and the SQLite schema stands in for each driver's column types, so
    // `quantity` reads as `integer` and `unit_price` as `numeric` under every driver.
    test('narrows each column aggregate by the model connection\'s driver', function (string $driver, array $types) {
        app()->instance(ModelAttributeResolver::class, new DriverOverrideModelAttributeResolver($driver));
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(ProductResource::class), Product::class)->analyze()->properties)
            ->keyBy('name');

        expect([$props['total_sold']['type'], $props['min_unit_price']['type'], $props['max_unit_price']['type']])
            ->toBe($types)
            ->and($props['orders_count']['type'])->toBe('number');
    })->with([
        'sqlite' => ['sqlite', ['number | null', 'number | null', 'number | null']],
        'mysql' => ['mysql', ['string | null', 'string | null', 'string | null']],
        'mariadb' => ['mariadb', ['string | null', 'string | null', 'string | null']],
        'pgsql' => ['pgsql', ['number | null', 'string | null', 'string | null']],
        'sqlsrv' => ['sqlsrv', ['number | null', 'number | null', 'number | null']],
    ]);

    // The aggregate is a subquery of the model's own query, so the model's connection returns it.
    test('narrows each column aggregate by the model\'s driver, not the related model\'s', function () {
        app()->instance(ModelAttributeResolver::class, new DriverOverrideModelAttributeResolver('sqlite', [Product::class => 'mysql']));
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(ProductResource::class), Product::class)->analyze()->properties)
            ->keyBy('name');

        expect([$props['total_sold']['type'], $props['min_unit_price']['type'], $props['max_unit_price']['type']])
            ->toBe(['string | null', 'string | null', 'string | null']);
    });
});

describe('ResourceAstAnalyzer with CategoryResource', function () {
    test('resolves self-referencing resource types', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $parent = collect($analysis->properties)->firstWhere('name', 'parent');
        $children = collect($analysis->properties)->firstWhere('name', 'children');

        expect($parent['type'])->toBe('CategoryResource | null')
            ->and($parent['optional'])->toBeTrue()
            ->and($children['type'])->toBe('CategoryResource[]')
            ->and($children['optional'])->toBeTrue();
    });

    // self:: and new self() expressions ———————————————————————————————————————

    test('self::collection() resolves to CategoryResource[]', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'children_self_collection');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource[]')
            ->and($prop['optional'])->toBeFalse();
    });

    test('self::collection() via $this->resource resolves to CategoryResource[]', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'children_self_resource_collection');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource[]')
            ->and($prop['optional'])->toBeFalse();
    });

    test('an empty-array default collapses into the array it defaults beside', function (string $name, string $expected) {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', $name);

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe($expected)
            ->and($prop['type'])->not->toContain('Record<')
            ->and($prop['type'])->not->toContain('never[]')
            ->and($prop['optional'])->toBeFalse();
    })->with([
        ['children_with_default', 'Category[]'],
        ['posts_with_default', 'PostResource[]'],
    ]);

    test('self::collection(...) first-class callable is a Closure, which json_encode() writes as {}', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'children_self_collection_first_callable');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('Record<string, never>')
            ->and($prop['optional'])->toBeFalse();
    });

    test('whenLoaded with self::collection() resolves to optional CategoryResource[]', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'children_when_self_collection');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource[]')
            ->and($prop['optional'])->toBeTrue();
    });

    test('whenLoaded with self::collection() via $this->resource resolves to optional CategoryResource[]', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'children_when_self_resource_collection');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource[]')
            ->and($prop['optional'])->toBeTrue();
    });

    test('whenLoaded with self::collection(...) FCC resolves to optional CategoryResource[]', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'children_when_self_collection_first_callable');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource[]')
            ->and($prop['optional'])->toBeTrue();
    });

    test('new self() resolves to CategoryResource', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_self');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('self::make() resolves to CategoryResource', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_make_self');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('new self() via $this->resource resolves to CategoryResource', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_resource_self');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('whenLoaded with new self() in closure resolves to optional CategoryResource', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_when_self');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('whenLoaded with new self() via $this->resource in closure resolves to optional CategoryResource', function () {
        $reflection = new ReflectionClass(CategoryResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_when_resource_self');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with FluentSelfResource', function () {
    test('new self($x)->fluentMethod() with a native : static return type preserves the resource type', function () {
        $reflection = new ReflectionClass(FluentSelfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_fluent');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('FluentSelfResource | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('self::make($x)->fluentMethod() preserves the resource type', function () {
        $reflection = new ReflectionClass(FluentSelfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_fluent_make');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('FluentSelfResource | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('a two-call fluent chain composes and still preserves the resource type', function () {
        $reflection = new ReflectionClass(FluentSelfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_fluent_chain');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('FluentSelfResource | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('a fluent method with no native return type falls back to the @return $this docblock', function () {
        $reflection = new ReflectionClass(FluentSelfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_fluent_docblock');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('FluentSelfResource | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('a chained method with a non-self return type resolves its body instead of degrading to unknown', function () {
        $reflection = new ReflectionClass(FluentSelfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_summary');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ id: number } | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('a non-self-returning method on a foreign resource class resolves that class-s own body', function () {
        $reflection = new ReflectionClass(FluentSelfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'foreign_summary');

        // CategoryResource::summary() returns ['slug' => $this->slug], so this is the real payload —
        // not CategoryResource, which the expression never yields.
        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ slug: string } | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('a chained method declaring ?static appends | null to the preserved resource type', function () {
        $reflection = new ReflectionClass(FluentSelfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Category::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'parent_fluent_nullable');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('FluentSelfResource | null')
            ->and($prop['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with InvoiceResource', function () {
    test('resolves when wrapping EnumResource::make as optional', function () {
        $reflection = new ReflectionClass(InvoiceResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Invoice::class);
        $analysis = $analyzer->analyze();

        $status = collect($analysis->properties)->firstWhere('name', 'status');

        expect($status['optional'])->toBeTrue();
    });

    test('latest_payment_only references the Payment model via Pick', function () {
        // latest_payment is an accessor returning Payment; every only() key is a plain Payment column, so
        // the analyzer references the emitted Payment model interface instead of an inline shape.
        $reflection = new ReflectionClass(InvoiceResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Invoice::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'latest_payment_only');

        expect($prop['type'])->toBe(
            "Pick<Payment, 'invoice_id' | 'status' | 'method' | 'currency' | 'amount' | 'reference' | 'paid_at'> | null",
        );
    });

    test('latest_payment_excluded references the Payment model via Pick of the complement', function () {
        // Every except() key is also a plain Payment column, so this references the model interface too.
        // Pick<> of the surviving columns matches Model::except()'s real runtime shape — it never
        // returns dueNotice (a mutator) or invoice, see tests/Feature/ModelOnlyExceptSemanticsTest.php.
        $reflection = new ReflectionClass(InvoiceResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Invoice::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', 'latest_payment_excluded');
        $type = (string) $prop['type'];

        preg_match_all("/'([a-zA-Z0-9_]+)'/", $type, $matches);
        $keys = $matches[1];
        sort($keys);

        expect($type)->toStartWith('Pick<Payment, ')
            ->and($type)->toEndWith('> | null')
            ->and($keys)->toBe(['created_at', 'id', 'updated_at']);
    });

    test('Pick/Omit accessor model filters register the Payment modelFqcn for import', function () {
        // Superseded the old embedded enum/model FQCN assertions (PaymentStatus/PaymentMethod/Currency and
        // a self-keyed Invoice FQCN embedded within the old inline shape): the resource now only needs to
        // import Payment itself — its own generated file already carries those enum and model imports.
        $reflection = new ReflectionClass(InvoiceResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Invoice::class);
        $analysis = $analyzer->analyze();

        expect($analysis->modelFqcns)
            ->toHaveKey('latest_payment_only', Payment::class)
            ->toHaveKey('latest_payment_excluded', Payment::class);
    });
});

describe('ResourceAstAnalyzer with DealResource', function () {
    test('resolves $this->property as direct property access', function () {
        $reflection = new ReflectionClass(DealResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Deal::class);
        $analysis = $analyzer->analyze();

        $status = collect($analysis->properties)->firstWhere('name', 'status');

        expect($status)->not->toBeNull()
            ->and($status['optional'])->toBeFalse();
    });

    test('resolves when with direct property value as optional', function () {
        $reflection = new ReflectionClass(DealResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Deal::class);
        $analysis = $analyzer->analyze();

        $closedAt = collect($analysis->properties)->firstWhere('name', 'closed_at');

        expect($closedAt['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with TrackingEventResource', function () {
    test('resolves direct properties when model attributes are available', function () {
        $reflection = new ReflectionClass(TrackingEventResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, TrackingEvent::class);
        $analysis = $analyzer->analyze();

        $status = collect($analysis->properties)->firstWhere('name', 'status');

        expect($status)->not->toBeNull()
            ->and($status['optional'])->toBeFalse();
    });

    test('resolves whenLoaded bare as optional', function () {
        $reflection = new ReflectionClass(TrackingEventResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, TrackingEvent::class);
        $analysis = $analyzer->analyze();

        $shipment = collect($analysis->properties)->firstWhere('name', 'shipment');

        expect($shipment['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with no model class', function () {
    test('returns unknown types when no model class provided', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, null);
        $analysis = $analyzer->analyze();

        $id = collect($analysis->properties)->firstWhere('name', 'id');

        expect($id['type'])->toBe('unknown');
    });
});

describe('ResourceAstAnalyzer with ReactionResource', function () {
    test('extracts whenLoaded properties as optional', function () {
        $reflection = new ReflectionClass(ReactionResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Reaction::class);
        $analysis = $analyzer->analyze();

        $article = collect($analysis->properties)->firstWhere('name', 'article');
        $user = collect($analysis->properties)->firstWhere('name', 'user');

        expect($article['optional'])->toBeTrue()
            ->and($user['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with OrderItemResource', function () {
    test('resolves Resource::make with whenLoaded', function () {
        $reflection = new ReflectionClass(OrderItemResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, OrderItem::class);
        $analysis = $analyzer->analyze();

        $product = collect($analysis->properties)->firstWhere('name', 'product');

        expect($product['type'])->toBe('ProductResource')
            ->and($product['optional'])->toBeTrue()
            ->and($analysis->nestedResources)->toHaveKey('product');
    });

    test('resolves bare whenLoaded as model type', function () {
        $reflection = new ReflectionClass(OrderItemResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, OrderItem::class);
        $analysis = $analyzer->analyze();

        expect($analysis->modelFqcns)->toHaveKey('order');
    });

    test('resolves BelongsTo with non-nullable FK without null', function () {
        $reflection = new ReflectionClass(OrderItemResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, OrderItem::class);
        $analysis = $analyzer->analyze();

        $order = collect($analysis->properties)->firstWhere('name', 'order');

        expect($order['type'])->toBe('Order');
    });

    test('order_limited only() with all-column keys references the Order model via Pick', function () {
        // order_limited = $this->order?->only('id', 'total') — both keys are plain Order columns, so the
        // analyzer now references the emitted Order model interface instead of re-deriving an inline shape.
        $reflection = new ReflectionClass(OrderItemResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, OrderItem::class);
        $analysis = $analyzer->analyze();

        $orderLimited = collect($analysis->properties)->firstWhere('name', 'order_limited');

        expect($orderLimited['type'])->toBe("Pick<Order, 'id' | 'total'> | null");
    });

    test('order_extended except() with all-column keys references the Order model via Pick of the complement', function () {
        // order_extended = $this->order->except('created_at', 'updated_at') — both excluded keys are plain
        // Order columns; Pick<> of the surviving columns matches ground truth exactly (Order also has
        // mutators and relations that except() never returns) — see tests/Feature/ModelOnlyExceptSemanticsTest.php.
        $reflection = new ReflectionClass(OrderItemResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, OrderItem::class);
        $analysis = $analyzer->analyze();

        $orderExtended = collect($analysis->properties)->firstWhere('name', 'order_extended');
        $type = (string) $orderExtended['type'];

        preg_match_all("/'([a-zA-Z0-9_]+)'/", $type, $matches);
        $keys = $matches[1];
        sort($keys);

        expect($type)->toStartWith('Pick<Order, ')
            ->and($type)->toEndWith('>')
            ->and($keys)->toBe([
                'billing_address', 'cancelled_at', 'currency', 'deleted_at', 'delivered_at', 'discount',
                'id', 'ip_address', 'notes', 'paid_at', 'payment_method', 'placed_at', 'shipped_at',
                'shipping_address', 'status', 'subtotal', 'tax', 'total', 'ulid', 'user_agent', 'user_id',
            ]);
    });

    test('Pick/Omit relation filters register the Order modelFqcn for import', function () {
        // Superseded the old embedded enum/model FQCN assertions: the inline expansion used to pull in
        // OrderStatus/PaymentMethod/Currency and the User/OrderItem FQCNs embedded within it directly.
        // Now the resource only needs to import Order itself.
        $reflection = new ReflectionClass(OrderItemResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, OrderItem::class);
        $analysis = $analyzer->analyze();

        expect($analysis->modelFqcns)
            ->toHaveKey('order_limited', Order::class)
            ->toHaveKey('order_extended', Order::class);
    });
});

describe('relation filters reference the emitted model interface', function () {
    test('only() on a belongsTo with all-column keys emits Pick of the model', function () {
        // CommentResource: post_limited = $this->post->only(['id', 'title']) — both keys are plain
        // Post columns, so the analyzer references the Post model interface instead of an inline shape.
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(CommentResource::class), Comment::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['post_limited']['type'])->toBe("Pick<Post, 'id' | 'title'>");
    });

    test('except() on a nullsafe belongsTo with all-column keys emits Pick of the complement, nullable', function () {
        // CommentResource: post_extended = $this->post?->except(['created_at', 'updated_at']). Post has
        // mutators and relations beyond its columns; Pick<Post, ...> of the surviving columns matches
        // Model::except()'s real runtime shape. See tests/Feature/ModelOnlyExceptSemanticsTest.php.
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(CommentResource::class), Comment::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['post_extended']['type'])->toStartWith('Pick<Post, ')
            ->and($props['post_extended']['type'])->not->toContain("'created_at'")
            ->and($props['post_extended']['type'])->not->toContain("'updated_at'")
            ->and($props['post_extended']['type'])->toEndWith('| null');
    });

    test('post_limited and post_extended register Post as their modelFqcn for import', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(CommentResource::class), Comment::class);
        $analysis = $analyzer->analyze();

        expect($analysis->modelFqcns)
            ->toHaveKey('post_limited', Post::class)
            ->toHaveKey('post_extended', Post::class);
    });

    test('only() keeps keys quoted and unions them', function () {
        // OrderItemResource: order_extended = $this->order->except('created_at', 'updated_at') — variadic
        // args, not nullsafe, so no ' | null' suffix on this one (order_limited covers the nullsafe case).
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(OrderItemResource::class), OrderItem::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['order_extended']['type'])->toMatch("/^Pick<Order, '[a-z_]+'( \| '[a-z_]+')*>$/");
    });

    test('a hasMany filter publishes the relation read, since it keeps whole models by primary key', function () {
        // PostResource: comments_limited = $this->comments->only(['id', 'content']) and comments = ->only('id',
        // 'content', 'user'). Eloquent\Collection::only() matches those strings against primary keys, never attributes.
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['comments_limited']['type'])->toBe('Comment[]')
            ->and($props['comments']['type'])->toBe('Comment[]');
    });

    test('a filter key that is an accessor still falls back to inline expansion', function () {
        // CommentResource: post_excerpt_only = $this->post->only(['id', 'excerpt']) — 'excerpt' is an
        // Attribute accessor on Post with no backing column, so the whole filter falls back to inline
        // (the result must NOT be a Pick/Omit reference).
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(CommentResource::class), Comment::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['post_excerpt_only']['type'])
            ->not->toContain('Pick<')
            ->not->toContain('Omit<')
            ->toBe('{ id: number; excerpt: string | null }');
    });
});

describe('ResourceAstAnalyzer with MapRelationFilterResource (relation-filter vs. ->map proxy guard order)', function () {
    test('$this->map->only([...]) resolves through the relation-filter guard, not the ->map proxy', function () {
        // Team::map() is a real BelongsTo named literally 'map'. Both guards in
        // analyzeValueExpression() structurally match $this->map->only([...]); only the
        // relation-filter guard running first keeps this a Pick<User, ...> instead of unknown.
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(MapRelationFilterResource::class), Team::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['map']['type'])->toBe("Pick<User, 'id' | 'name'>");
    });
});

describe('ResourceAstAnalyzer with ShipmentResource', function () {
    test('extracts all expected property names', function () {
        $reflection = new ReflectionClass(ShipmentResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Shipment::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('carrier', 'status', 'tracking_number');
    });

    test('resolves mergeWhen with complex expression', function () {
        $reflection = new ReflectionClass(ShipmentResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Shipment::class);
        $analysis = $analyzer->analyze();

        $transitTime = collect($analysis->properties)->firstWhere('name', 'transit_time');

        expect($transitTime)->not->toBeNull()
            ->and($transitTime['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer returns empty analysis', function () {
    test('returns default ResourceAnalysis for empty properties', function () {
        $analysis = new ResourceAnalysis;

        expect($analysis->properties)->toBe([])
            ->and($analysis->wrappedEnums)->toBe([])
            ->and($analysis->nestedResources)->toBe([])
            ->and($analysis->customImports)->toBe([])
            ->and($analysis->directEnumFqcns)->toBe([])
            ->and($analysis->modelFqcns)->toBe([]);
    });
});

describe('ResourceAstAnalyzer edge cases', function () {
    test('returns empty analysis when resource has no toArray method', function () {
        $reflection = new ReflectionClass(EmptyResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        expect($analysis->properties)->toBe([])
            ->and($analysis->wrappedEnums)->toBe([])
            ->and($analysis->nestedResources)->toBe([]);
    });

    test('returns empty analysis when toArray does not return array literal', function () {
        $reflection = new ReflectionClass(DelegatingResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        expect($analysis->properties)->toBe([])
            ->and($analysis->wrappedEnums)->toBe([])
            ->and($analysis->nestedResources)->toBe([]);
    });

    test('resolves bare whenLoaded relation as collection type', function () {
        $reflection = new ReflectionClass(OrderResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Order::class);
        $analysis = $analyzer->analyze();

        $items = collect($analysis->properties)->firstWhere('name', 'items');

        expect($items['type'])->toBe('OrderItem[]')
            ->and($items['optional'])->toBeTrue()
            ->and($analysis->modelFqcns)->toHaveKey('items');
    });

    test('resolves direct enum property types from model', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $id = collect($analysis->properties)->firstWhere('name', 'id');
        $title = collect($analysis->properties)->firstWhere('name', 'title');

        expect($id['type'])->toBe('number')
            ->and($title['type'])->toBe('string');
    });

    test('resolves nullable model attributes with null union', function () {
        $reflection = new ReflectionClass(OrderResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Order::class);
        $analysis = $analyzer->analyze();

        $total = collect($analysis->properties)->firstWhere('name', 'total');

        expect($total['type'])->toContain('string');
    });

    test('resolves enum FQCN from EnumResource::make for model property', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        expect(collect($analysis->properties)->firstWhere('name', 'status')['type'])->toBe('AsEnum<typeof Status>')
            ->and($analysis->wrapConstFqcns('status'))->toBe([Status::class])
            ->and(new ResourceTransformer(PostResource::class)->data()->valueImports)
            ->toBe(['../../enums' => ['Priority', 'Status', 'Visibility']]);
    });

    test('resolves enum FQCN from new EnumResource for model property', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        expect(array_intersect_key(
            array_column($analysis->properties, 'type', 'name'),
            array_flip(['status_new', 'visibility_new', 'priority_new']),
        ))->toBe([
            'status_new' => 'AsEnum<typeof Status>',
            'visibility_new' => 'AsEnum<typeof Visibility> | null',
            'priority_new' => 'AsEnum<typeof Priority> | null',
        ])
            ->and($analysis->wrapConstFqcns('status_new'))->toBe([Status::class])
            ->and($analysis->wrapConstFqcns('visibility_new'))->toBe([Visibility::class])
            ->and($analysis->wrapConstFqcns('priority_new'))->toBe([Priority::class]);
    });

    test('resolves direct enum property from whenHas', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $phone = collect($analysis->properties)->firstWhere('name', 'phone');

        expect($phone['type'])->not->toBe('unknown');
    });

    test('resolves singular relation from bare whenLoaded', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $profile = collect($analysis->properties)->firstWhere('name', 'profile');

        expect($profile['type'])->toBe('Profile | null')
            ->and($profile['optional'])->toBeTrue();
    });

    test('resolves singular relation without null when nullable_relations is false', function () {
        config()->set('ts-publish.models.nullable_relations', false);

        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $profile = collect($analysis->properties)->firstWhere('name', 'profile');

        expect($profile['type'])->toBe('Profile');
    });
});

describe('ResourceAstAnalyzer JsonResource base delegation', function () {
    test('returns model attributes when resource has no toArray method and model is known', function () {
        $reflection = new ReflectionClass(EmptyWithMixinResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($analysis->properties)->not->toBeEmpty()
            ->and($names)->toContain('id')
            ->and($names)->toContain('name')
            ->and($names)->toContain('email');
    });

    test('returns model attributes when resource delegates to parent::toArray with model', function () {
        $reflection = new ReflectionClass(DelegatingWithMixinResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($analysis->properties)->not->toBeEmpty()
            ->and($names)->toContain('id')
            ->and($names)->toContain('name')
            ->and($names)->toContain('email');
    });

    test('spreads model attributes from JsonResource base plus child keys', function () {
        $reflection = new ReflectionClass(SpreadJsonBaseResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('name')
            ->and($names)->toContain('full_name');
    });

    test('spread child key appears after model attributes', function () {
        $reflection = new ReflectionClass(SpreadJsonBaseResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');
        $idIndex = array_search('id', $names, true);
        $fullNameIndex = array_search('full_name', $names, true);

        expect($idIndex)->toBeLessThan($fullNameIndex);
    });

    test('model attributes are not optional', function () {
        $reflection = new ReflectionClass(EmptyWithMixinResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $id = collect($analysis->properties)->firstWhere('name', 'id');

        expect($id['optional'])->toBeFalse();
    });

    test('nullable model attributes include null union', function () {
        $reflection = new ReflectionClass(EmptyWithMixinResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $bio = collect($analysis->properties)->firstWhere('name', 'bio');

        expect($bio['type'])->toContain('| null');
    });

    test('enum cast attributes populate directEnumFqcns', function () {
        $reflection = new ReflectionClass(DelegatingWithMixinResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        expect($analysis->directEnumFqcns)->toHaveKey('role');
    });

    test('still returns empty when no toArray and no model is known', function () {
        $reflection = new ReflectionClass(EmptyResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        expect($analysis->properties)->toBe([]);
    });

    test('still returns empty when delegating and no model is known', function () {
        $reflection = new ReflectionClass(DelegatingResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        expect($analysis->properties)->toBe([]);
    });
});

describe('ResourceAstAnalyzer with OrderDetailResource', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderDetailResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('resolves whenLoaded with value argument as optional', function () {
        $user = collect($this->analysis->properties)->firstWhere('name', 'user');

        expect($user['type'])->toBe('UserResource')
            ->and($user['optional'])->toBeTrue()
            ->and($this->analysis->nestedResources)->toHaveKey('user');
    });

    test('resolves EnumResource::make inside mergeWhen', function () {
        expect(collect($this->analysis->properties)->firstWhere('name', 'payment_status')['type'] ?? null)
            ->toStartWith('AsEnum<typeof ')
            ->and($this->analysis->wrapConstFqcns('payment_status'))->toHaveCount(1);
    });

    test('resolves direct enum property inside mergeWhen', function () {
        $paymentCurrency = collect($this->analysis->properties)->firstWhere('name', 'payment_currency');

        expect($paymentCurrency)->not->toBeNull()
            ->and($paymentCurrency['optional'])->toBeTrue();
    });

    test('resolves Resource::make inside mergeWhen', function () {
        $shippingUser = collect($this->analysis->properties)->firstWhere('name', 'shipping_user');

        expect($shippingUser['type'])->toBe('UserResource')
            ->and($shippingUser['optional'])->toBeTrue()
            ->and($this->analysis->nestedResources)->toHaveKey('shipping_user');
    });

    test('resolves bare whenLoaded inside mergeWhen', function () {
        $orderItems = collect($this->analysis->properties)->firstWhere('name', 'order_items');

        expect($orderItems)->not->toBeNull()
            ->and($orderItems['optional'])->toBeTrue()
            ->and($this->analysis->modelFqcns)->toHaveKey('order_items');
    });
});

describe('ResourceAstAnalyzer with QuirkyResource', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(QuirkyResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('skips bare string values with null key', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->not->toContain('bare_value');
    });

    test('keeps integer keyed items', function () {
        $props = collect($this->analysis->properties)->keyBy('name');

        expect($props['42']['type'])->toBe('string');
    });

    test('resolves when with single arg as unknown optional', function () {
        $flag = collect($this->analysis->properties)->firstWhere('name', 'flag');

        expect($flag['type'])->toBe('unknown')
            ->and($flag['optional'])->toBeTrue();
    });

    test('extracts properties from $this->merge([...]) as non-optional', function () {
        $extra = collect($this->analysis->properties)->firstWhere('name', 'extra');

        expect($extra)->not->toBeNull()
            ->and($extra['type'])->toBe('string')
            ->and($extra['optional'])->toBeFalse();
    });

    test('handles mergeWhen with single arg gracefully', function () {
        // $this->mergeWhen(true) with 1 arg — mergeWhen requires 2 args
        expect($this->analysis->properties)->toBeArray();
    });

    test('resolves mergeWhen with closure returning array as optional properties', function () {
        $dynamic = collect($this->analysis->properties)->firstWhere('name', 'dynamic');

        expect($dynamic)->not->toBeNull()
            ->and($dynamic['type'])->toBe('string')
            ->and($dynamic['optional'])->toBeTrue();
    });

    // Str::upper() declares a conditional `@return` whose every branch is a string; even a null note sends `''`.
    test('resolves a non-resource static call by the return type it declares', function () {
        $formatted = collect($this->analysis->properties)->firstWhere('name', 'formatted');

        expect($formatted['type'])->toBe('string');
    });

    test('resolves Resource::make with non-conditional arg as non-optional', function () {
        $plainUser = collect($this->analysis->properties)->firstWhere('name', 'plain_user');

        expect($plainUser['type'])->toBe('UserResource')
            ->and($plainUser['optional'])->toBeFalse();
    });

    test('resolves Resource::make with no args as non-optional', function () {
        $emptyUser = collect($this->analysis->properties)->firstWhere('name', 'empty_user');

        expect($emptyUser['type'])->toBe('UserResource')
            ->and($emptyUser['optional'])->toBeFalse();
    });

    test('resolves EnumResource::make with no args as unknown', function () {
        $emptyEnum = collect($this->analysis->properties)->firstWhere('name', 'empty_enum');

        expect($emptyEnum['type'])->toBe('unknown');
    });

    test('resolves EnumResource::make first-class callable as the Closure it is', function () {
        $fccEnum = collect($this->analysis->properties)->firstWhere('name', 'fcc_enum');

        expect($fccEnum['type'])->toBe('Record<string, never>')
            ->and($fccEnum['optional'])->toBeFalse();
    });

    test('resolves EnumResource::collection first-class callable as the Closure it is', function () {
        $fccEnumCollection = collect($this->analysis->properties)->firstWhere('name', 'fcc_enum_collection');

        expect($fccEnumCollection['type'])->toBe('Record<string, never>')
            ->and($fccEnumCollection['optional'])->toBeFalse();
    });

    test('resolves nonexistent model attribute as unknown', function () {
        $fakeField = collect($this->analysis->properties)->firstWhere('name', 'fake_field');

        expect($fakeField['type'])->toBe('unknown');
    });

    test('resolves nonexistent relation from bare whenLoaded as unknown', function () {
        $fakeRelation = collect($this->analysis->properties)->firstWhere('name', 'fake_relation');

        expect($fakeRelation['type'])->toBe('unknown')
            ->and($fakeRelation['optional'])->toBeTrue();
    });

    test('handles mergeWhen with unusual array items', function () {
        $normalKey = collect($this->analysis->properties)->firstWhere('name', 'normal_merge_key');

        expect($normalKey)->not->toBeNull()
            ->and($normalKey['optional'])->toBeTrue();
    });

    test('resolves EnumResource::make with non-enum property as unknown', function () {
        $notEnum = collect($this->analysis->properties)->firstWhere('name', 'not_enum');

        expect($notEnum['type'])->toBe('unknown');
    });

    test('resolves new EnumResource with no args as unknown', function () {
        $emptyNewEnum = collect($this->analysis->properties)->firstWhere('name', 'empty_new_enum');

        expect($emptyNewEnum['type'])->toBe('unknown');
    });

    test('resolves new EnumResource with non-property arg as unknown', function () {
        $varNewEnum = collect($this->analysis->properties)->firstWhere('name', 'var_new_enum');

        expect($varNewEnum['type'])->toBe('unknown');
    });
});

describe('ResourceAstAnalyzer with non-existent model', function () {
    test('handles non-existent model class gracefully', function () {
        $reflection = new ReflectionClass(UserResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, 'App\Models\NonExistentModel');
        $analysis = $analyzer->analyze();

        $role = collect($analysis->properties)->firstWhere('name', 'role');
        $profile = collect($analysis->properties)->firstWhere('name', 'profile');
        $phone = collect($analysis->properties)->firstWhere('name', 'phone');

        expect($role['type'])->toBe('unknown')
            ->and($profile['type'])->toBe('unknown')
            ->and($profile['optional'])->toBeTrue()
            ->and($phone['type'])->toBe('unknown')
            ->and($phone['optional'])->toBeTrue()
            ->and($analysis->wrappedEnums)->toBeEmpty()
            ->and($analysis->modelFqcns)->toBeEmpty();
    });
});

describe('ResourceAstAnalyzer with parent::toArray spread', function () {
    test('resolves properties from ...parent::toArray()', function () {
        $reflection = new ReflectionClass(ApiPostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        // Parent PostResource supplies id/title/content; ApiPostResource re-declares the three enum keys.
        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('title')
            ->and($names)->toContain('content');
    });

    test('parent properties appear before child properties', function () {
        $reflection = new ReflectionClass(ApiPostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');
        $idIndex = array_search('id', $names, true);
        $statusIndex = array_search('status', $names, true);

        expect($idIndex)->toBeLessThan($statusIndex);
    });

    test('child overrides clear parent enum resource tracking for overridden keys', function () {
        $reflection = new ReflectionClass(ApiPostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $data = new ResourceTransformer(ApiPostResource::class)->data();

        // The child overrides status/visibility/priority with plain props; the _new variants stay untouched.
        expect(array_intersect_key(
            array_column($analysis->properties, 'type', 'name'),
            array_flip(['status', 'visibility', 'priority', 'status_new', 'visibility_new', 'priority_new']),
        ))->toBe([
            'status' => 'StatusType',
            'status_new' => 'AsEnum<typeof Status>',
            'visibility' => 'VisibilityType | null',
            'visibility_new' => 'AsEnum<typeof Visibility> | null',
            'priority' => 'PriorityType | null',
            'priority_new' => 'AsEnum<typeof Priority> | null',
        ])
            ->and($data->valueImports)->toBe(['../../enums' => ['Priority', 'Status', 'Visibility']])
            ->and($data->typeImports['../../enums'] ?? [])->toBe(['PriorityType', 'StatusType', 'VisibilityType'])
            ->and($analysis->wrappedEnums)
            ->not->toHaveKey('status')
            ->not->toHaveKey('visibility')
            ->not->toHaveKey('priority')
            ->and($analysis->wrapConstFqcns('status_new'))->toBe([Status::class])
            ->and($analysis->wrapConstFqcns('visibility_new'))->toBe([Visibility::class])
            ->and($analysis->wrapConstFqcns('priority_new'))->toBe([Priority::class]);
    });

    test('inherits customImports from parent trait TsCasts', function () {
        $reflection = new ReflectionClass(ExtendedAddressResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        expect($analysis->customImports)
            ->toHaveKey('@/types/geo')
            ->and($analysis->customImports['@/types/geo'])->toContain('GeoPoint');
    });
});

describe('ResourceAstAnalyzer with trait method spread', function () {
    test('resolves properties from ...$this->traitMethod() spread', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('morphValue');
    });

    test('trait spread properties appear before inline properties', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');
        $morphIndex = array_search('morphValue', $names, true);
        $idIndex = array_search('id', $names, true);

        expect($morphIndex)->toBeLessThan($idIndex);
    });

    test('resolves PHPDoc @return array shape types for trait method spread', function () {
        $reflection = new ReflectionClass(PostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $morphValue = collect($analysis->properties)->firstWhere('name', 'morphValue');

        expect($morphValue['type'])->toBe('string');
    });

    test('trait spread properties are resolved for AddressResource', function () {
        $reflection = new ReflectionClass(AddressResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Address::class);
        $analysis = $analyzer->analyze();

        $morphValue = collect($analysis->properties)->firstWhere('name', 'morphValue');

        expect($morphValue['type'])->toBe('string');
    });

    test('trait spread flows through parent::toArray to child', function () {
        $reflection = new ReflectionClass(ApiPostResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        // morphValue comes from PostResource's trait spread, inherited via parent::toArray
        expect($names)->toContain('morphValue');
    });
});

describe('ResourceAstAnalyzer with mutually recursive spread methods', function () {
    it('does not recurse forever when two spread methods reference each other', function () {
        $reflection = new ReflectionClass(MutuallyRecursiveSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Team::class);
        $analysis = $analyzer->analyze();

        $props = collect($analysis->properties)->keyBy('name');

        expect($props)->toHaveKey('name')
            ->and($props['name']['type'])->toBe('string');
    });
});

describe('ResourceAstAnalyzer with a case-mismatched spread call site', function () {
    it('resolves a spread method whose call-site casing differs from its declaration', function () {
        $reflection = new ReflectionClass(CaseSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $props = collect($analysis->properties)->keyBy('name');

        expect($props['id']['type'])->toBe('number')
            ->and($props['case_title']['type'])->toBe('string');
    });
});

describe('ResourceAstAnalyzer with a bare method-call return', function () {
    it('resolves a toArray that returns a method call, transitively', function () {
        $reflection = new ReflectionClass(BareMethodReturnResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Team::class);
        $analysis = $analyzer->analyze();

        $props = collect($analysis->properties)->keyBy('name');

        expect($props)->toHaveKey('id')
            ->and($props['id']['type'])->toBe('number')
            ->and($props)->toHaveKey('slug')
            ->and($props['slug']['type'])->toBe('string');
    });
});

describe('ResourceAstAnalyzer with a non-$this receiver in a spread method chain', function () {
    it('does not resolve a method call whose receiver is not $this, even when its name collides with a real method', function () {
        $reflection = new ReflectionClass(NonThisReceiverSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Team::class);
        $analysis = $analyzer->analyze();

        $props = collect($analysis->properties)->keyBy('name');

        // outer() returns $this->helper()->wrongCall() — helper() is not $this, so the resource's
        // own wrongCall() (which returns 'leaked') must not be resolved just because the name matches.
        expect($props)->toHaveKey('id')
            ->and($props)->not->toHaveKey('leaked')
            ->and($props)->not->toHaveKey('unrelated');
    });
});

describe('ResourceAstAnalyzer non-array return', function () {
    test('merges a returned array_merge() of array literals', function () {
        $reflection = new ReflectionClass(NonArrayReturnResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        expect($analysis)->toBeInstanceOf(ResourceAnalysis::class)
            ->and(array_column($analysis->properties, 'type', 'name'))->toBe(['id' => 'number', 'name' => 'string']);
    });

    test('array_merge and the spread form agree on a key redeclared over a parent', function () {
        // inlineModelFqcns is a positional queue aliasPropertyType() walks against the rendered type
        // string, so a merge strategy that concatenates per-argument analyses doubles it while the
        // string keeps two tokens — the child's arms then alias to the parent's models.
        $spread = new ResourceAstAnalyzer(new ReflectionClass(MergeSpreadChildResource::class), Warehouse::class)->analyze();
        $merge = new ResourceAstAnalyzer(new ReflectionClass(MergeArrayMergeChildResource::class), Warehouse::class)->analyze();

        expect($merge->inlineModelFqcns)->toBe(['who' => [CrmUser::class, User::class]])
            ->and($merge->inlineModelFqcns)->toBe($spread->inlineModelFqcns)
            ->and(array_column($merge->properties, 'type', 'name'))->toBe(['who' => 'User | User | null'])
            ->and(array_column($merge->properties, 'type', 'name'))->toBe(array_column($spread->properties, 'type', 'name'));
    });

    test('returns empty analysis for a returned call it cannot read statically', function () {
        $reflection = new ReflectionClass(UnreadableReturnResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        expect($analysis)->toBeInstanceOf(ResourceAnalysis::class)
            ->and($analysis->properties)->toBe([]);
    });
});

describe('ResourceAstAnalyzer trait spread doc type branches', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(TraitSpreadCoverageResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $this->analysis = $analyzer->analyze();
    });

    test('skips doc type resolution for already-known property types', function () {
        $id = collect($this->analysis->properties)->firstWhere('name', 'id');

        // id resolves to number from model, not overridden by docType 'string'
        expect($id['type'])->toBe('number');
    });

    test('resolves callable PHPDoc types via tsMap', function () {
        $dateVal = collect($this->analysis->properties)->firstWhere('name', 'date_val');

        // datetime maps to a callable in tsMap
        expect($dateVal['type'])->toBe('string');
    });

    test('passes through unmapped PHPDoc types as-is', function () {
        $customVal = collect($this->analysis->properties)->firstWhere('name', 'custom_val');

        // CustomObject is not in tsMap, passed through directly
        expect($customVal['type'])->toBe('CustomObject');
    });

    test('includes properties from trait methods without docblocks — type inferred from body', function () {
        $plain = collect($this->analysis->properties)->firstWhere('name', 'plain');

        expect($plain)->not->toBeNull()
            ->and($plain['type'])->toBe('string'); // strtoupper() resolves to string
    });

    test('includes properties from trait methods without array shape annotation — type inferred from body', function () {
        $basic = collect($this->analysis->properties)->firstWhere('name', 'basic');

        expect($basic)->not->toBeNull()
            ->and($basic['type'])->toBe('string'); // strtolower() resolves to string
    });

    test('resolves multiline @return array shape types', function () {
        $firstName = collect($this->analysis->properties)->firstWhere('name', 'firstName');
        $lastName = collect($this->analysis->properties)->firstWhere('name', 'lastName');
        $isActive = collect($this->analysis->properties)->firstWhere('name', 'isActive');

        expect($firstName['type'])->toBe('string')
            ->and($lastName['type'])->toBe('string')
            ->and($isActive['type'])->toBe('boolean');
    });

    test('applies TsCasts type overrides on trait methods', function () {
        $location = collect($this->analysis->properties)->firstWhere('name', 'location');

        expect($location['type'])->toBe('GeoPoint');
    });

    test('applies TsCasts optional flag on trait methods', function () {
        $flag = collect($this->analysis->properties)->firstWhere('name', 'flag');

        expect($flag['type'])->toBe('string | null')
            ->and($flag['optional'])->toBeTrue();
    });

    test('adds new properties from TsCasts on trait methods', function () {
        $extra = collect($this->analysis->properties)->firstWhere('name', 'extra');

        expect($extra)->not->toBeNull()
            ->and($extra['type'])->toBe('Record<string, unknown>')
            ->and($extra['optional'])->toBeFalse();
    });

    test('populates customImports from TsCasts import paths', function () {
        expect($this->analysis->customImports)->toBe(['@/types/geo' => ['GeoPoint']]);
    });
});

describe('ResourceAstAnalyzer with OrderSummaryResource', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderSummaryResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('resolves accessor column (is_paid) via reflection', function () {
        $isPaid = collect($this->analysis->properties)->firstWhere('name', 'is_paid');

        expect($isPaid)->not->toBeNull()
            ->and($isPaid['type'])->toBe('boolean')
            ->and($isPaid['optional'])->toBeFalse();
    });

    test('resolves pure mutator (item_count) via reflection', function () {
        $itemCount = collect($this->analysis->properties)->firstWhere('name', 'item_count');

        expect($itemCount)->not->toBeNull()
            ->and($itemCount['type'])->toBe('number')
            ->and($itemCount['optional'])->toBeFalse();
    });

    test('resolves pure mutator (formatted_total) via reflection', function () {
        $formattedTotal = collect($this->analysis->properties)->firstWhere('name', 'formatted_total');

        expect($formattedTotal)->not->toBeNull()
            ->and($formattedTotal['type'])->toBe('string')
            ->and($formattedTotal['optional'])->toBeFalse();
    });

    test('resolves direct relation access (user) to model type', function () {
        $user = collect($this->analysis->properties)->firstWhere('name', 'user');

        expect($user)->not->toBeNull()
            ->and($user['type'])->toBe('User')
            ->and($user['optional'])->toBeFalse();
    });

    test('tracks direct relation model FQCN', function () {
        expect($this->analysis->modelFqcns)->toHaveKey('user');
    });

    test('resolves enum cast column (status) correctly', function () {
        $status = collect($this->analysis->properties)->firstWhere('name', 'status');

        expect($status)->not->toBeNull()
            ->and($status['type'])->toBe('OrderStatusType')
            ->and($status['optional'])->toBeFalse();
    });

    test('resolves regular DB column (total) correctly', function () {
        $total = collect($this->analysis->properties)->firstWhere('name', 'total');

        expect($total)->not->toBeNull()
            ->and($total['type'])->toBe('string')
            ->and($total['optional'])->toBeFalse();
    });

    test('tracks direct enum FQCN for enum cast column', function () {
        expect($this->analysis->directEnumFqcns)->toHaveKey('status');
    });

    // Laravel runs the getter, which declares a non-null string, for a NULL column too.
    test('resolves the accessor on a nullable column (notes) by its getter\'s non-null return', function () {
        $notes = collect($this->analysis->properties)->firstWhere('name', 'notes');

        expect($notes)->not->toBeNull()
            ->and($notes['type'])->toBe('string')
            ->and($notes['optional'])->toBeFalse()
            ->and((new Order)->setRawAttributes(['notes' => null])->notes)->toBe('');
    });

    test('resolves write-only mutator (search_index) to unknown', function () {
        $searchIndex = collect($this->analysis->properties)->firstWhere('name', 'search_index');

        expect($searchIndex)->not->toBeNull()
            ->and($searchIndex['type'])->toBe('unknown')
            ->and($searchIndex['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer with OrderCountsResource', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderCountsResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('resolves items_count virtual attribute (withCount) to number', function () {
        $itemsCount = collect($this->analysis->properties)->firstWhere('name', 'items_count');

        expect($itemsCount)->not->toBeNull()
            ->and($itemsCount['type'])->toBe('number')
            ->and($itemsCount['optional'])->toBeFalse();
    });

    test('resolves items_exists virtual attribute (withExists) to boolean', function () {
        $itemsExists = collect($this->analysis->properties)->firstWhere('name', 'items_exists');

        expect($itemsExists)->not->toBeNull()
            ->and($itemsExists['type'])->toBe('boolean')
            ->and($itemsExists['optional'])->toBeFalse();
    });

    test('resolves camelCase access to the formatted_total accessor', function () {
        $formattedTotalCamel = collect($this->analysis->properties)->firstWhere('name', 'formatted_total_camel');

        expect($formattedTotalCamel)->not->toBeNull()
            ->and($formattedTotalCamel['type'])->toBe('string')
            ->and($formattedTotalCamel['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer with OrderOnlyResource (spread only)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderOnlyResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('only spread includes exactly the listed properties', function () {
        $names = array_column($this->analysis->properties, 'name');

        // One needle per `not->toContain()`: Pest's opposite expectation passes on the first absent needle,
        // so a multi-needle call only asserts "at least one is missing" — which is how 'notes', named in
        // only() and correctly emitted, sat unchecked in the excluded list behind 'ulid'.
        expect($names)->toContain('id', 'total', 'status')
            ->and($names)->toContain('user')
            ->and($names)->toContain('notes')
            ->and($names)->not->toContain('ulid')
            ->and($names)->not->toContain('subtotal')
            ->and($names)->not->toContain('tax');
    });

    test('resolves types for only-listed properties', function () {
        $id = collect($this->analysis->properties)->firstWhere('name', 'id');
        $total = collect($this->analysis->properties)->firstWhere('name', 'total');
        $status = collect($this->analysis->properties)->firstWhere('name', 'status');

        expect($id['type'])->toBe('number')
            ->and($total['type'])->toBe('string')
            ->and($status['type'])->toBe('OrderStatusType');
    });

    test('preserves enum FQCN through only filter', function () {
        expect($this->analysis->directEnumFqcns)->toHaveKey('status')
            ->and($this->analysis->directEnumFqcns)->not->toHaveKey('total');
    });

    test('manual keys alongside only spread are preserved', function () {
        $user = collect($this->analysis->properties)->firstWhere('name', 'user');

        expect($user)->not->toBeNull()
            ->and($user['type'])->toBe('UserResource')
            ->and($user['optional'])->toBeTrue();
    });

    test('only() keeps an explicitly-named write-only mutator that except() would omit', function () {
        // Model::only() resolves through getAttribute(), which does return search_index (as null)
        // — unlike Model::except()/toArray(), which never returns it at all. Naming it in only()
        // is the caller's own explicit choice, so buildModelDelegatedAnalysis() must not drop it.
        $searchIndex = collect($this->analysis->properties)->firstWhere('name', 'search_index');

        expect($searchIndex)->not->toBeNull()
            ->and($searchIndex['type'])->toBe('unknown');
    });
});

describe('ResourceAstAnalyzer with OnlyValueResource (only() off a relation receiver)', function () {
    test('only() keeps typed virtual keys at the top level and references the model in value position', function () {
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(OnlyValueResource::class), Post::class)->analyze()->properties)->keyBy('name');

        expect($props['comments_count']['type'])->toBe('number')
            ->and($props['summary']['type'])->toBe("Pick<Post, 'id' | 'title'>")
            ->and($props['category']['type'])->toBe("Pick<Category, 'id' | 'name'> | null");
    });

    test('a filter call with no literal key list publishes Record<string, unknown> instead of falling to unknown', function () {
        // $this->only($request->input('fields')) names no keys to Pick<>, but the receiver rule still knows the value
        // is an attribute-keyed array, the same Record<string, unknown> reflection gave before the rule owned the call.
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(OnlyValueResource::class), Post::class)->analyze()->properties)->keyBy('name');

        expect($props['dynamic']['type'])->toBe('Record<string, unknown>')
            ->and($props['dynamic_category']['type'])->toBe('Record<string, unknown> | null');
    });
});

describe('ResourceAstAnalyzer with ProxyFilterDirectResource and ProxyFilterWrappedResource (only()/except() through $this->resource)', function () {
    test('the direct spelling publishes a typed Pick<> or column for every filter', function () {
        $data = (new ResourceTransformer(ProxyFilterDirectResource::class))->data();

        expect(array_map(fn (array $property): string => $property['type'], $data->properties))->toBe([
            'id' => 'number',
            'title' => 'string',
            'summary' => "Pick<Post, 'id' | 'title'>",
            'without_body' => "Pick<Post, 'id' | 'title' | 'user_id' | 'status' | 'published_at' | 'rating' | 'category' | 'deleted_at' | 'created_at' | 'updated_at' | 'category_id' | 'visibility' | 'priority' | 'word_count' | 'reading_time_minutes' | 'featured_image_url' | 'is_pinned'>",
            'author_brief' => "Pick<User, 'id' | 'name'>",
            'author_rest' => "Pick<User, 'id' | 'name' | 'email_verified_at' | 'password' | 'options' | 'remember_token' | 'created_at' | 'updated_at' | 'role' | 'membership_level' | 'phone' | 'avatar' | 'bio' | 'settings' | 'last_login_at' | 'last_login_ip'>",
            'author_maybe' => "Pick<User, 'id' | 'name'> | null",
            'fields_own' => 'Record<string, unknown>',
            'fields_author' => 'Record<string, unknown>',
            'except_own' => 'Record<string, unknown>',
            'except_author' => 'Record<string, unknown>',
            'comments_by_key' => 'Comment[]',
            'comments_listed' => 'Comment[]',
            'comments_by_ids' => 'Comment[]',
            'comments_maybe' => 'Comment[] | null',
            'comments_mapped' => '{ id: number; content: string }[]',
            'comments_nullsafe' => 'Comment[] | null',
            'comment_ids' => 'number[]',
        ]);
    });

    test('$this->resource publishes exactly what $this publishes, apart from the interface name', function () {
        $direct = (new ResourceTransformer(ProxyFilterDirectResource::class))->data();
        $wrapped = (new ResourceTransformer(ProxyFilterWrappedResource::class))->data();

        expect($wrapped->properties)->toBe($direct->properties)
            ->and($wrapped->typeImports)->toBe($direct->typeImports)
            ->and($wrapped->valueImports)->toBe($direct->valueImports);
    });
});

describe('ResourceAstAnalyzer with ReleaseColumnsResource (filters inside the model itself)', function () {
    test('a model method body and an accessor getter both publish the Pick<>', function () {
        // `$this` is the model in both bodies, and each carries the model's channel, so each keeps the Pick<>.
        $getter = "{ named: Pick<Release, 'major' | 'minor'>; rest: Pick<Release, 'id' | 'major' | 'minor' | 'created_at' | "
            ."'updated_at'>; picked: Record<string, unknown>; left: Record<string, unknown> }";
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(ReleaseColumnsResource::class), Release::class)->analyze()->properties)->keyBy('name');
        $accessor = resolve(ModelAttributeResolver::class)->resolveAttribute(Release::class, 'column_picks');

        expect($props['columns']['type'])->toBe($getter)
            ->and($props['picks']['type'])->toBe($getter)
            ->and($accessor['type'])->toBe($getter)
            ->and($accessor['classFqcns'])->toBe([Release::class]);
    });
});

describe('ResourceAstAnalyzer with CommentRelationFiltersResource (relation filters inside the model itself)', function () {
    test('a model method body publishes its relation filters as the accessor reading them does', function () {
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(CommentRelationFiltersResource::class), Comment::class)->analyze()->properties)->keyBy('name');

        expect($props['summary']['type'])->toBe(
            "{ id: number; author: Pick<User, 'id' | 'name'>; author_role: Pick<User, 'id' | 'role'> | null; "
            .'post_fields: Record<string, unknown>; replies: Comment[]; kept_replies: Comment[] | null; '
            .'reply_previews: { id: number; content: string }[] }',
        )->and($props['summary']['type'])->toBe($props['picks']['type']);
    });

    test('a model method body reading that accessor publishes the filters its own body would', function () {
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(CommentRelationFiltersResource::class), Comment::class)->analyze()->properties)->keyBy('name');

        expect($props['picks_summary']['type'])->toBe('{ id: number; picks: '.$props['summary']['type'].' }');
    });

    test('an accessor getter publishes the Pick<> and the to-many relation read, with their imports', function () {
        $expected = "{ id: number; author: Pick<User, 'id' | 'name'>; author_role: Pick<User, 'id' | 'role'> | null; "
            .'post_fields: Record<string, unknown>; replies: Comment[]; kept_replies: Comment[] | null; '
            .'reply_previews: { id: number; content: string }[] }';
        $result = resolve(AstEngine::class)->analyze(CommentRelationFiltersResource::class);
        $props = collect($result->properties)->keyBy('name');
        $accessor = resolve(ModelAttributeResolver::class)->resolveAttribute(Comment::class, 'relation_picks');

        expect($props['picks']['type'])->toBe($expected)
            ->and($accessor['type'])->toBe($expected)
            ->and($accessor['classFqcns'])->toBe([User::class, Comment::class])
            ->and($result->typeImports)->toBe(['./workbench/app/models' => ['Comment', 'User']]);
    });
});

describe('ResourceAstAnalyzer reading an accessor whose type names a class', function () {
    // Each key names a class only through the accessor it reads, and no key shares an accessor's name, so the only
    // import a key can get is the one its read carries.
    test('each read carries the class the accessor names into the resource imports', function (string $resource, array $types, array $imports) {
        $result = resolve(AstEngine::class)->analyze($resource);
        $props = collect($result->properties)->mapWithKeys(fn (array $prop) => [$prop['name'] => $prop['type']])->all();

        expect(array_intersect_key($props, $types))->toBe($types)
            ->and($result->typeImports)->toBe(['./workbench/app/models' => $imports]);
    })->with([
        'a typed closure parameter and a nullsafe relation chain' => [BulletinBoardResource::class, [
            'lists' => 'Comment[][]',
            'lead_pick' => "Pick<User, 'id' | 'name'> | null",
        ], ['Comment', 'User']],
        'a relation chain and an untyped closure parameter over a docblock accessor' => [BulletinFeedResource::class, [
            'lead_list' => 'Comment[]',
            'owner_list' => 'User[]',
        ], ['Comment', 'User']],
        'pluck() and a shape a closure parameter builds' => [BulletinArchiveResource::class, [
            'plucked' => 'Comment[][]',
            'rows' => "{ author: Pick<User, 'id' | 'name'> }[]",
            'own_picks' => "Pick<Bulletin, 'id' | 'title'>[]",
        ], ['Bulletin', 'Comment', 'User']],
        'a relation chain, a closure parameter and pluck() inside whenLoaded()' => [BulletinLoadedResource::class, [
            'lead_list' => 'Comment[]',
            'lead_owner' => 'User',
            'own_picks' => "Pick<Bulletin, 'id' | 'title'>[]",
        ], ['Bulletin', 'Comment', 'User']],
        'the resource\'s own model through $this->resource, whenAppended() and whenHas()' => [BulletinResource::class, [
            'list' => 'Comment[]',
            'picked' => "Pick<User, 'id' | 'name'>",
            'own' => "Pick<Bulletin, 'id' | 'title'>",
        ], ['Bulletin', 'Comment', 'User']],
        'a $resource property its docblock types' => [BulletinWrappedResource::class, [
            'list' => 'Comment[]',
            'owned_by' => 'User',
        ], ['Comment', 'User']],
        'a spread model\'s appended filters' => [BulletinDigestSpreadResource::class, [
            'comment_list' => 'Comment[]',
            'author_pick' => "Pick<User, 'id' | 'name'>",
            'own_pick' => "Pick<BulletinDigest, 'id' | 'title'>",
        ], ['BulletinDigest', 'Comment', 'User']],
        'a spread model\'s appended docblock accessor' => [BulletinOwnershipSpreadResource::class, [
            'owner' => 'User',
        ], ['User']],
    ]);

    test('a value-less whenHas() or whenAppended() carries every enum the accessor names', function (string $resource) {
        $result = resolve(AstEngine::class)->analyze($resource);

        expect(collect($result->properties)->firstWhere('name', 'review_level')['type'] ?? null)->toBe('StatusType | PriorityType | null')
            ->and($result->typeImports)->toBe(['./workbench/app/enums' => ['PriorityType', 'StatusType']]);
    })->with([
        'whenHas()' => [WarehouseReviewHasResource::class],
        'whenAppended()' => [WarehouseReviewAppendedResource::class],
    ]);

    test('$this->accessor under a key no accessor shares carries its #[TsType] import', function () {
        $result = resolve(AstEngine::class)->analyze(WarehouseSettingsResource::class);

        expect(collect($result->properties)->firstWhere('name', 'settings')['type'] ?? null)->toBe('MenuSettingsType | null')
            ->and($result->typeImports)->toBe(['@js/types/settings' => ['MenuSettingsType']]);
    });

    test('whenAppended() carries the #[TsType] import of the accessor it reads', function () {
        $result = resolve(AstEngine::class)->analyze(AppendedCustomImportResource::class);

        expect(collect($result->properties)->firstWhere('name', 'settings')['type'] ?? null)->toBe('MenuSettingsType | null')
            ->and($result->typeImports)->toBe(['@js/types/settings' => ['MenuSettingsType']]);
    });

    test('a model method body making the same reads publishes them with their classes', function () {
        $props = collect(resolve(AstEngine::class)->analyze(BulletinBoardResource::class)->properties)->keyBy('name');

        expect($props['summary']['type'])->toBe("{ comment_lists: Comment[][]; lead_author: Pick<User, 'id' | 'name'> | null; id: number }");
    });
});

describe('ResourceAstAnalyzer with OrderExceptResource (direct return)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderExceptResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('except excludes the listed properties', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->not->toContain('ip_address')
            ->and($names)->not->toContain('user_agent');
    });

    test('except includes non-excluded properties with correct types', function () {
        $id = collect($this->analysis->properties)->firstWhere('name', 'id');
        $total = collect($this->analysis->properties)->firstWhere('name', 'total');
        $status = collect($this->analysis->properties)->firstWhere('name', 'status');

        expect($id)->not->toBeNull()
            ->and($id['type'])->toBe('number')
            ->and($total)->not->toBeNull()
            ->and($total['type'])->toBe('string')
            ->and($status)->not->toBeNull()
            ->and($status['type'])->toBe('OrderStatusType');
    });

    test('except preserves enum FQCNs for non-excluded columns', function () {
        expect($this->analysis->directEnumFqcns)->toHaveKey('status');
    });

    test('except preserves the model FQCN of a class-typed accessor', function () {
        // summary_items types as Store[] off the model's own accessor docblock; without the FQCN on
        // the analysis nothing but ResourceTransformer's own model lookup could import that token.
        expect($this->analysis->modelFqcns)->toHaveKey('summary_items')
            ->and($this->analysis->modelFqcns['summary_items'])->toBe(AdminStoreModel::class);
    });

    test('nullable non-enum cast column includes null in type', function () {
        // paid_at is a nullable datetime cast — validates the regular cast branch adds | null
        $paidAt = collect($this->analysis->properties)->firstWhere('name', 'paid_at');

        expect($paidAt)->not->toBeNull()
            ->and($paidAt['type'])->toBe('string | null');
    });

    test('except() omits a write-only mutator Model::except() could never produce', function () {
        // search_index has no getter and no docblock generic, so it is never a real member of
        // the attributes bag except() derives its property set from — unlike a named exclusion,
        // it must never surface as `search_index: unknown`.
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->not->toContain('search_index');
    });
});

describe('ResourceAstAnalyzer with OrderFilterEdgeResource (edge cases)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderFilterEdgeResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, null))->analyze();
    });

    test('variable arg in only() is gracefully skipped', function () {
        // ...$this->only($request->input(...)) has non-Array_ arg — returns null, skipped
        expect($this->analysis->properties)->toBeArray();
    });

    test('empty array in except() is gracefully skipped', function () {
        // ...$this->except([]) has empty keys — returns null, skipped
        expect($this->analysis->properties)->toBeArray();
    });

    test('valid keys with no model returns empty analysis', function () {
        // ...$this->only(['id', 'name']) has valid keys but no model — buildModelDelegatedAnalysis returns null
        expect($this->analysis->properties)->toBeEmpty()
            ->and($this->analysis->directEnumFqcns)->toBeEmpty();
    });
});

describe('ResourceAstAnalyzer with TagResource (first-class callable collection)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(TagResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Tag::class))->analyze();
    });

    test('does not crash on Resource::collection(...) first-class callable syntax', function () {
        expect($this->analysis)->toBeInstanceOf(ResourceAnalysis::class);
    });

    test('resolves first-class callable collection to resource array type', function () {
        $posts = collect($this->analysis->properties)->firstWhere('name', 'posts');
        $products = collect($this->analysis->properties)->firstWhere('name', 'products');

        expect($posts)->not->toBeNull()
            ->and($posts['type'])->toBe('PostResource[]')
            ->and($posts['optional'])->toBeTrue()
            ->and($products)->not->toBeNull()
            ->and($products['type'])->toBe('ProductResource[]')
            ->and($products['optional'])->toBeTrue();
    });

    test('tracks nested resource FQCNs for first-class callable collections', function () {
        expect($this->analysis->nestedResources)->toHaveKey('posts')
            ->and($this->analysis->nestedResources)->toHaveKey('products');
    });
});

describe('ResourceAstAnalyzer with OrderClosureResource', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderClosureResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('resolves arrow function returning $this->property', function () {
        $statusArrow = collect($this->analysis->properties)->firstWhere('name', 'status_arrow');

        expect($statusArrow)->not->toBeNull()
            ->and($statusArrow['optional'])->toBeTrue();
    });

    test('resolves arrow function returning Resource::make()', function () {
        $userArrow = collect($this->analysis->properties)->firstWhere('name', 'user_arrow');

        expect($userArrow)->not->toBeNull()
            ->and($userArrow['type'])->toBe('UserResource')
            ->and($userArrow['optional'])->toBeTrue();
    });

    test('resolves arrow function returning Resource::collection()', function () {
        $itemsArrow = collect($this->analysis->properties)->firstWhere('name', 'items_arrow');

        expect($itemsArrow)->not->toBeNull()
            ->and($itemsArrow['type'])->toBe('OrderItemResource[]')
            ->and($itemsArrow['optional'])->toBeTrue();
    });

    test('resolves full closure with return statement', function () {
        $notesClosure = collect($this->analysis->properties)->firstWhere('name', 'notes_closure');

        expect($notesClosure)->not->toBeNull()
            ->and($notesClosure['type'])->toBe('string')
            ->and($notesClosure['optional'])->toBeTrue();
    });

    test('resolves mergeWhen with closure returning array as optional', function () {
        $shippedAt = collect($this->analysis->properties)->firstWhere('name', 'shipped_at');
        $tracking = collect($this->analysis->properties)->firstWhere('name', 'tracking');

        expect($shippedAt)->not->toBeNull()
            ->and($shippedAt['optional'])->toBeTrue()
            ->and($tracking)->not->toBeNull()
            ->and($tracking['optional'])->toBeTrue();
    });

    test('resolves merge with closure returning array as non-optional', function () {
        $currencyLabel = collect($this->analysis->properties)->firstWhere('name', 'currency_label');

        expect($currencyLabel)->not->toBeNull()
            ->and($currencyLabel['optional'])->toBeFalse();
    });

    test('resolves merge with array literal as non-optional', function () {
        $totalDisplay = collect($this->analysis->properties)->firstWhere('name', 'total_display');

        expect($totalDisplay)->not->toBeNull()
            ->and($totalDisplay['type'])->toBe('string')
            ->and($totalDisplay['optional'])->toBeFalse();
    });

    test('tracks nested resource FQCNs from closure expressions', function () {
        expect($this->analysis->nestedResources)->toHaveKey('user_arrow')
            ->and($this->analysis->nestedResources)->toHaveKey('items_arrow');
    });
});

describe('ResourceAstAnalyzer with UserCollection (explicit $collects)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(UserCollection::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection))->analyze();
    });

    test('resolves $this->collection to singular resource array type', function () {
        $data = collect($this->analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('UserResource[]')
            ->and($data['optional'])->toBeFalse();
    });

    test('tracks singular resource FQCN in nestedResources', function () {
        expect($this->analysis->nestedResources)
            ->toHaveKey('data')
            ->and($this->analysis->nestedResources['data'])->toBe(UserResource::class);
    });

    test('resolves non-collection properties normally', function () {
        $hasAdmin = collect($this->analysis->properties)->firstWhere('name', 'has_admin');

        expect($hasAdmin)->not->toBeNull()
            ->and($hasAdmin['type'])->toBe('boolean');
    });
});

describe('ResourceAstAnalyzer with OrderCollection (explicit $collects)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(OrderCollection::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection))->analyze();
    });

    test('resolves $this->collection via explicit $collects property', function () {
        $data = collect($this->analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('OrderResource[]')
            ->and($data['optional'])->toBeFalse();
    });

    test('tracks OrderResource FQCN in nestedResources', function () {
        expect($this->analysis->nestedResources)
            ->toHaveKey('data')
            ->and($this->analysis->nestedResources['data'])->toBe(OrderResource::class);
    });

    test('resolves $this->collection->count() to number', function () {
        $totalCount = collect($this->analysis->properties)->firstWhere('name', 'total_count');

        expect($totalCount)->not->toBeNull()
            ->and($totalCount['type'])->toBe('number')
            ->and($totalCount['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer with MiscCollection (unresolvable singular)', function () {
    test('lists unknown items when singular resource cannot be resolved', function () {
        $reflection = new ReflectionClass(MiscCollection::class);
        $analysis = (new ResourceAstAnalyzer($reflection))->analyze();

        $data = collect($analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('unknown[]')
            ->and($analysis->nestedResources)->not->toHaveKey('data');
    });
});

describe('ResourceAstAnalyzer with bare function call spread', function () {
    test('resolves bare function call trait methods as spread properties', function () {
        $reflection = new ReflectionClass(BareFuncCallResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Comment::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('morphValue')
            ->toContain('id')
            ->toContain('computed')
            ->toContain('date_val')
            ->toContain('custom_val')
            ->toContain('plain')
            ->toContain('basic')
            ->toContain('firstName')
            ->toContain('lastName')
            ->toContain('isActive')
            ->toContain('location')
            ->toContain('flag')
            ->toContain('extra');
    });

    test('resolves PHPDoc types from bare function call spreads', function () {
        $reflection = new ReflectionClass(BareFuncCallResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Comment::class);
        $analysis = $analyzer->analyze();

        $morphValue = collect($analysis->properties)->firstWhere('name', 'morphValue');
        $firstName = collect($analysis->properties)->firstWhere('name', 'firstName');
        $isActive = collect($analysis->properties)->firstWhere('name', 'isActive');

        expect($morphValue['type'])->toBe('string')
            ->and($firstName['type'])->toBe('string')
            ->and($isActive['type'])->toBe('boolean');
    });

    test('resolves TsCasts from bare function call spreads', function () {
        $reflection = new ReflectionClass(BareFuncCallResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Comment::class);
        $analysis = $analyzer->analyze();

        $location = collect($analysis->properties)->firstWhere('name', 'location');
        $flag = collect($analysis->properties)->firstWhere('name', 'flag');
        $extra = collect($analysis->properties)->firstWhere('name', 'extra');

        expect($location['type'])->toBe('GeoPoint')
            ->and($flag['type'])->toBe('string | null')
            ->and($flag['optional'])->toBeTrue()
            ->and($extra['type'])->toBe('Record<string, unknown>')
            ->and($analysis->customImports)->toHaveKey('@/types/geo');
    });
});

describe('ResourceAstAnalyzer with variable-return trait method spreads', function () {
    test('resolves base array properties from variable return', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('id')
            ->toContain('baseKey')
            ->toContain('always');
    });

    test('resolves PHPDoc types on variable-return method', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $baseKey = collect($analysis->properties)->firstWhere('name', 'baseKey');

        expect($baseKey['type'])->toBe('string');
    });

    test('marks unconditional dim assignments as not optional', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $always = collect($analysis->properties)->firstWhere('name', 'always');

        expect($always)->not->toBeNull()
            ->and($always['optional'])->toBeFalse()
            ->and($always['type'])->toBe('string'); // strtoupper() → string
    });

    test('marks conditional dim assignments inside if blocks as optional', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $conditionalKey = collect($analysis->properties)->firstWhere('name', 'conditionalKey');
        $sometimes = collect($analysis->properties)->firstWhere('name', 'sometimes');

        expect($conditionalKey)->not->toBeNull()
            ->and($conditionalKey['optional'])->toBeTrue()
            ->and($conditionalKey['type'])->toBe('string') // strtolower() → string
            ->and($sometimes)->not->toBeNull()
            ->and($sometimes['optional'])->toBeTrue()
            ->and($sometimes['type'])->toBe('string'); // strtolower() → string
    });

    test('marks elseif and else branch assignments as optional', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $ifBranch = collect($analysis->properties)->firstWhere('name', 'ifBranch');
        $elseifBranch = collect($analysis->properties)->firstWhere('name', 'elseifBranch');
        $elseBranch = collect($analysis->properties)->firstWhere('name', 'elseBranch');

        expect($ifBranch['optional'])->toBeTrue()
            ->and($elseifBranch['optional'])->toBeTrue()
            ->and($elseBranch['optional'])->toBeTrue();
    });

    test('resolves all properties from all variable-return methods', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('id')
            ->toContain('baseKey')
            ->toContain('conditionalKey')
            ->toContain('always')
            ->toContain('sometimes')
            ->toContain('ifBranch')
            ->toContain('elseifBranch')
            ->toContain('elseBranch');
    });

    test('resolves a spread method whose return is itself a method call, transitively', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        // includeFromMethodCall() returns $this->includeNonAnalyzable(), which now resolves.
        $dynamic = collect($analysis->properties)->firstWhere('name', 'dynamic');

        expect($dynamic)->not->toBeNull()
            ->and($dynamic['type'])->toBe('string');
    });

    test('marks conditional base array assignment properties as optional', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $conditionalBaseKey = collect($analysis->properties)->firstWhere('name', 'conditionalBaseKey');

        expect($conditionalBaseKey)->not->toBeNull()
            ->and($conditionalBaseKey['optional'])->toBeTrue();
    });

    test('marks foreach loop dim assignments as optional', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $foreachKey = collect($analysis->properties)->firstWhere('name', 'foreachKey');

        expect($foreachKey)->not->toBeNull()
            ->and($foreachKey['optional'])->toBeTrue();
    });

    test('marks for loop dim assignments as optional', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $forKey = collect($analysis->properties)->firstWhere('name', 'forKey');

        expect($forKey)->not->toBeNull()
            ->and($forKey['optional'])->toBeTrue();
    });

    test('marks while loop dim assignments as optional', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $whileKey = collect($analysis->properties)->firstWhere('name', 'whileKey');

        expect($whileKey)->not->toBeNull()
            ->and($whileKey['optional'])->toBeTrue();
    });

    test('marks do-while dim assignments before any break or continue as required', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $doWhileKey = collect($analysis->properties)->firstWhere('name', 'doWhileKey');

        expect($doWhileKey)->not->toBeNull()
            ->and($doWhileKey['optional'])->toBeFalse();
    });

    test('keeps a do-while dim assignment optional when the first pass can skip it', function (string $key) {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $prop = collect($analysis->properties)->firstWhere('name', $key);

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeTrue();
    })->with([
        'inside a branch' => 'doWhileBranchKey',
        'after a break' => 'doWhileAfterBreakKey',
        'after a continue' => 'doWhileAfterContinueKey',
        'in a do-while under a branch' => 'doWhileUnderBranchKey',
    ]);

    test('resolves all loop properties in variable-return methods', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('foreachKey')
            ->toContain('forKey')
            ->toContain('whileKey')
            ->toContain('doWhileKey');
    });

    test('de-duplicates repeated key assignments keeping correct optionality', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $statusProps = collect($analysis->properties)->where('name', 'status');

        expect($statusProps)->toHaveCount(1);

        expect($statusProps->first()['optional'])->toBeFalse();
    });

    test('resolves strtolower/strtoupper function calls to string in if/elseif/else branches', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $ifBranch = collect($analysis->properties)->firstWhere('name', 'ifBranch');
        $elseifBranch = collect($analysis->properties)->firstWhere('name', 'elseifBranch');
        $elseBranch = collect($analysis->properties)->firstWhere('name', 'elseBranch');

        expect($ifBranch['type'])->toBe('string')
            ->and($elseifBranch['type'])->toBe('string')
            ->and($elseBranch['type'])->toBe('string');
    });

    test('resolves strtoupper() inside conditional base array assignment to string', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $conditionalBaseKey = collect($analysis->properties)->firstWhere('name', 'conditionalBaseKey');

        expect($conditionalBaseKey['type'])->toBe('string');
    });

    test('resolves strtolower/strtoupper inside loop bodies to string', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $foreachKey = collect($analysis->properties)->firstWhere('name', 'foreachKey');
        $forKey = collect($analysis->properties)->firstWhere('name', 'forKey');
        $whileKey = collect($analysis->properties)->firstWhere('name', 'whileKey');
        $doWhileKey = collect($analysis->properties)->firstWhere('name', 'doWhileKey');

        expect($foreachKey['type'])->toBe('string')
            ->and($forKey['type'])->toBe('string')
            ->and($whileKey['type'])->toBe('string')
            ->and($doWhileKey['type'])->toBe('string');
    });

    test('resolves strtolower() on unconditional + conditional duplicate key to string', function () {
        $reflection = new ReflectionClass(VarReturnSpreadResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, User::class);
        $analysis = $analyzer->analyze();

        $status = collect($analysis->properties)->firstWhere('name', 'status');

        expect($status['type'])->toBe('string')
            ->and($status['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer with ApiArticleResource (abstract parent + only + enum)', function () {
    test('resolves properties from parent CommonResource trait method spreads', function () {
        $reflection = new ReflectionClass(ApiArticleResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Article::class);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('morphValue')
            ->toContain('firstName')
            ->toContain('lastName')
            ->toContain('isActive')
            ->toContain('location')
            ->toContain('flag');
    });

    test('resolves $this->only() spread properties with Article model types', function () {
        $reflection = new ReflectionClass(ApiArticleResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Article::class);
        $analysis = $analyzer->analyze();

        $title = collect($analysis->properties)->firstWhere('name', 'title');
        $slug = collect($analysis->properties)->firstWhere('name', 'slug');
        $excerpt = collect($analysis->properties)->firstWhere('name', 'excerpt');
        $body = collect($analysis->properties)->firstWhere('name', 'body');

        expect($title['type'])->toBe('string')
            ->and($slug['type'])->toBe('string')
            ->and($excerpt['type'])->toBe('string | null')
            ->and($body['type'])->toBe('string');
    });

    test('resolves EnumResource::make to ArticleStatus enum', function () {
        $reflection = new ReflectionClass(ApiArticleResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Article::class);
        $analysis = $analyzer->analyze();

        expect(collect($analysis->properties)->firstWhere('name', 'status')['type'])->toBe('AsEnum<typeof ArticleStatus>')
            ->and($analysis->wrapConstFqcns('status'))->toBe([ArticleStatus::class])
            ->and(new ResourceTransformer(ApiArticleResource::class)->data()->valueImports)
            ->toBe(['../../enums' => ['ArticleStatus', 'ContentType']]);
    });

    test('resolves new EnumResource to ContentType enum', function () {
        $reflection = new ReflectionClass(ApiArticleResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Article::class);
        $analysis = $analyzer->analyze();

        expect(collect($analysis->properties)->firstWhere('name', 'content_type')['type'])->toBe('AsEnum<typeof ContentType>')
            ->and($analysis->wrapConstFqcns('content_type'))->toBe([ContentType::class]);
    });

    test('resolves whenLoaded author as optional with User model', function () {
        $reflection = new ReflectionClass(ApiArticleResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Article::class);
        $analysis = $analyzer->analyze();

        $author = collect($analysis->properties)->firstWhere('name', 'author');

        expect($author['type'])->toBe('User')
            ->and($author['optional'])->toBeTrue()
            ->and($analysis->modelFqcns)->toHaveKey('author');
    });

    test('child only id overrides parent trait id', function () {
        $reflection = new ReflectionClass(ApiArticleResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Article::class);
        $analysis = $analyzer->analyze();

        // CommonResource's trait 'id' is string via PHPDoc; the child's only(['id']) resolves it on Article.
        $id = collect($analysis->properties)->firstWhere('name', 'id');

        expect($id['type'])->toBe('number');
    });
});

describe('ResourceAstAnalyzer with CommonResource (spread guard release)', function () {
    it('does not keep a spread method marked visited after the locator returned nothing', function () {
        $analyzer = new class(new ReflectionClass(CommonResource::class), Comment::class) extends ResourceAstAnalyzer
        {
            public function spread(string $method): ?ResourceAnalysis
            {
                return $this->analyzeThisMethodSpread($method);
            }
        };

        app()->instance(MethodLocator::class, new class
        {
            public function locate(string $class, string $method): mixed
            {
                return null;
            }
        });
        expect($analyzer->spread('includeTypedExtras'))->toBeNull();

        app()->forgetInstance(MethodLocator::class);
        expect($analyzer->spread('includeTypedExtras'))->not->toBeNull();
    });
});

describe('ResourceAstAnalyzer with MediaTypeResource (model-less enum resource)', function () {
    test('early null return guard does not prevent array analysis', function () {
        $reflection = new ReflectionClass(MediaTypeResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('name', 'value', 'meta');
    });

    test('wrapped resource name property resolves to the enum\'s Kind alias', function () {
        $reflection = new ReflectionClass(MediaTypeResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $name = collect($analysis->properties)->firstWhere('name', 'name');

        expect($name['type'])->toBe('MediaTypeKind');
    });

    test('wrapped resource value property resolves to the published enum\'s value type', function () {
        $reflection = new ReflectionClass(MediaTypeResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $value = collect($analysis->properties)->firstWhere('name', 'value');

        expect($value['type'])->toBe('MediaTypeType');
    });

    test('inline array value is analyzed as inline object type', function () {
        $reflection = new ReflectionClass(MediaTypeResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $meta = collect($analysis->properties)->firstWhere('name', 'meta');

        expect($meta['type'])->toStartWith('{ ')->toEndWith(' }')
            ->toContain('extensions: string[]')
            ->toContain('maxSizeMb: number')
            ->toContain('icon: string');
    });

    test('generic this method call infers type from return annotation', function () {
        $reflection = new ReflectionClass(MediaTypeResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $meta = collect($analysis->properties)->firstWhere('name', 'meta');

        // maxSizeMb(): int → number, icon(): string → string
        expect($meta['type'])->toContain('maxSizeMb: number')
            ->toContain('icon: string');
    });

    test('$this->resource->method() resolves return type from wrapped class', function () {
        $reflection = new ReflectionClass(MediaTypeResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $meta = collect($analysis->properties)->firstWhere('name', 'meta');

        // MediaType::extensions() declares only array, so its match of string lists types it.
        expect($meta['type'])->toContain('extensions: string[]');
    });
});

describe('ResourceAstAnalyzer @var union docblock edge cases', function () {
    test('null-first @var docblock resolves the enum\'s value type', function () {
        $reflection = new ReflectionClass(EnumNullFirstResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $value = collect($analysis->properties)->firstWhere('name', 'value');

        expect($value['type'])->toBe('MediaTypeType');
    });

    test('model-backed resource using $this->resource->prop resolves model attribute type', function () {
        $reflection = new ReflectionClass(ModelWrappedPropResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $title = collect($analysis->properties)->firstWhere('name', 'title');

        expect($title['type'])->toBe('string');
    });
});

describe('ResourceAstAnalyzer with MediaTypeInstanceOfResource (instanceof guard clause)', function () {
    test('instanceof guard clause does not prevent array analysis', function () {
        $reflection = new ReflectionClass(MediaTypeInstanceOfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($names)->toContain('name', 'value', 'meta');
    });

    test('wrapped resource name property resolves to the enum\'s Kind alias via instanceof hint', function () {
        $reflection = new ReflectionClass(MediaTypeInstanceOfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $name = collect($analysis->properties)->firstWhere('name', 'name');

        expect($name['type'])->toBe('MediaTypeKind');
    });

    test('wrapped resource value property resolves to the published enum\'s value type via instanceof hint', function () {
        $reflection = new ReflectionClass(MediaTypeInstanceOfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $value = collect($analysis->properties)->firstWhere('name', 'value');

        expect($value['type'])->toBe('MediaTypeType');
    });

    test('inline array includes resolved method types via instanceof hint', function () {
        $reflection = new ReflectionClass(MediaTypeInstanceOfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $meta = collect($analysis->properties)->firstWhere('name', 'meta');

        expect($meta['type'])->toStartWith('{ ')->toEndWith(' }')
            ->toContain('extensions: string[]')
            ->toContain('maxSizeMb: number')
            ->toContain('icon: string');
    });
});

describe('ResourceAstAnalyzer with MediaTypeUnknownResource (no type hints)', function () {
    test('produces unknown types when no @var or instanceof hints exist', function () {
        $reflection = new ReflectionClass(MediaTypeUnknownResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $name = collect($analysis->properties)->firstWhere('name', 'name');
        $value = collect($analysis->properties)->firstWhere('name', 'value');

        expect($name['type'])->toBe('unknown');
        expect($value['type'])->toBe('unknown');
    });
});

describe('ResourceAstAnalyzer with MediaTypePositiveInstanceOfResource (positive instanceof guard)', function () {
    test('positive instanceof guard resolves enum type for properties', function () {
        $reflection = new ReflectionClass(MediaTypePositiveInstanceOfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $name = collect($analysis->properties)->firstWhere('name', 'name');
        $value = collect($analysis->properties)->firstWhere('name', 'value');

        expect($name['type'])->toBe('MediaTypeKind');
        expect($value['type'])->toBe('MediaTypeType');
    });

    test('empty inline array resolves to never[], the shape json_encode actually emits', function () {
        $reflection = new ReflectionClass(MediaTypePositiveInstanceOfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $empty = collect($analysis->properties)->firstWhere('name', 'empty');

        expect($empty['type'])->toBe('never[]');
    });

    test('inline array with optional key marks it as optional', function () {
        $reflection = new ReflectionClass(MediaTypePositiveInstanceOfResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $meta = collect($analysis->properties)->firstWhere('name', 'meta');

        expect($meta['type'])->toContain('label?:');
    });
});

describe('ResourceAstAnalyzer with UnitEnumResource (unit enum wrapping)', function () {
    test('unit enum name resolves to its published type, which is its names', function () {
        $reflection = new ReflectionClass(UnitEnumResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $name = collect($analysis->properties)->firstWhere('name', 'name');

        expect($name['type'])->toBe('VisibilityType');
    });

    test('unit enum value falls back to string | number', function () {
        $reflection = new ReflectionClass(UnitEnumResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $value = collect($analysis->properties)->firstWhere('name', 'value');

        expect($value['type'])->toBe('string | number');
    });

    test('unknown enum property resolves to unknown', function () {
        $reflection = new ReflectionClass(UnitEnumResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection);
        $analysis = $analyzer->analyze();

        $custom = collect($analysis->properties)->firstWhere('name', 'custom');

        expect($custom['type'])->toBe('unknown');
    });
});

describe('ResourceAstAnalyzer with ModelWrappedPropResource (model $this->resource->prop)', function () {
    test('model property accessed through $this->resource-> resolves correctly', function () {
        $reflection = new ReflectionClass(ModelWrappedPropResource::class);
        $analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $analysis = $analyzer->analyze();

        $title = collect($analysis->properties)->firstWhere('name', 'title');

        expect($title['type'])->toBe('string');
    });
});

describe('ResourceAstAnalyzer with SpreadWithClosureResource (Bug 1: findBestArrayReturn scope boundary)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(SpreadWithClosureResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, User::class))->analyze();
    });

    test('selects the outer toArray return, not the nested closure return', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->not->toContain('profile_bio')
            ->and($names)->not->toContain('profile_avatar')
            ->and($names)->not->toContain('profile_theme')
            ->and($names)->not->toContain('profile_locale');
    });

    test('includes model attributes from ...parent::toArray() spread', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('name')
            ->and($names)->toContain('email');
    });

    test('includes the whenLoaded key as an optional property', function () {
        $metadata = collect($this->analysis->properties)->firstWhere('name', 'metadata');

        expect($metadata)->not->toBeNull()
            ->and($metadata['optional'])->toBeTrue();
    });

    test('whenLoaded closure resolves to an inline object type', function () {
        $metadata = collect($this->analysis->properties)->firstWhere('name', 'metadata');

        expect($metadata)->not->toBeNull()
            ->and($metadata['type'])->toContain('profile_bio')
            ->and($metadata['type'])->toContain('profile_avatar')
            ->and($metadata['type'])->toContain('profile_theme')
            ->and($metadata['type'])->toContain('profile_locale');
    });

    test('model attributes appear before the whenLoaded key', function () {
        $names = array_column($this->analysis->properties, 'name');
        $idIndex = array_search('id', $names, true);
        $metadataIndex = array_search('metadata', $names, true);

        expect($idIndex)->toBeLessThan($metadataIndex);
    });
});

describe('ResourceAstAnalyzer with GuardClauseClosureResource (Bug 2: resolveClosureReturnExpression guard clause)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(GuardClauseClosureResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('resolves closure past guard clause to the data array, not null', function () {
        $buyer = collect($this->analysis->properties)->firstWhere('name', 'buyer');

        expect($buyer)->not->toBeNull()
            ->and($buyer['type'])->not->toBe('null')
            ->and($buyer['type'])->toContain('name')
            ->and($buyer['type'])->toContain('email');
    });

    test('resolves chained $this->relation->property types against the related model', function () {
        $buyer = collect($this->analysis->properties)->firstWhere('name', 'buyer');

        // $this->user->name is an accessor on User with return type string
        expect($buyer['type'])->toContain('name: string')
            // $this->user->email is a column on User (string)
            ->and($buyer['type'])->toContain('email: string');
    });

    test('whenLoaded with guard-clause closure is optional', function () {
        $buyer = collect($this->analysis->properties)->firstWhere('name', 'buyer');

        expect($buyer)->not->toBeNull()
            ->and($buyer['optional'])->toBeTrue();
    });

    test('explicit properties are still extracted alongside the closure key', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('total')
            ->and($names)->toContain('buyer');
    });
});

describe('ResourceAstAnalyzer with SpreadWithGuardClauseClosureResource (Bug 1 + Bug 2 combined)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(SpreadWithGuardClauseClosureResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('selects the outer toArray return, not the nested closure return', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->not->toContain('phone')
            ->and($names)->not->toContain('avatar')
            ->and($names)->not->toContain('role');
    });

    test('includes model attributes from ...parent::toArray() spread', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('total');
    });

    test('includes the customer whenLoaded key as an optional property', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        expect($customer)->not->toBeNull()
            ->and($customer['optional'])->toBeTrue();
    });

    test('customer closure resolves past guard clause to inline object shape', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        expect($customer)->not->toBeNull()
            ->and($customer['type'])->not->toBe('null')
            ->and($customer['type'])->toContain('name')
            ->and($customer['type'])->toContain('email')
            ->and($customer['type'])->toContain('phone')
            ->and($customer['type'])->toContain('avatar')
            ->and($customer['type'])->toContain('role');
    });

    test('resolves $variable->property types against the related model', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // $user->name — accessor on User with string return type
        expect($customer['type'])->toContain('name: string')
            // $user->email — string column on User
            ->and($customer['type'])->toContain('email: string')
            // $user->phone — nullable string column on User
            ->and($customer['type'])->toContain('phone: string | null')
            // $user->avatar — nullable string column on User
            ->and($customer['type'])->toContain('avatar: string | null');
    });

    test('resolves $variable->accessor against the related model', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // $user->is_premium — accessor on User with bool return type
        expect($customer['type'])->toContain('is_premium: boolean');
    });

    test('resolves $variable enum-cast property against the related model', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // $user->role — cast to Role enum on User, nullable
        expect($customer['type'])->toContain('role: RoleType | null');
    });

    test('resolves $variable->method() return type against the related model', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // $user->nameTitled() — instance method on User with : string return type
        expect($customer['type'])->toContain('name_titled: string');
    });

    test('resolves $variable::staticMethod() return type against the related model', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // $user::morphValue() — static method on User with : string return type
        expect($customer['type'])->toContain('morph: string');
    });

    test('model attributes appear before the customer whenLoaded key', function () {
        $names = array_column($this->analysis->properties, 'name');
        $idIndex = array_search('id', $names, true);
        $customerIndex = array_search('customer', $names, true);

        expect($idIndex)->toBeLessThan($customerIndex);
    });

    test('enum FQCNs from inside inline object are propagated to directEnumFqcns', function () {
        // $user->role is cast to Role::class inside the nested inline object for customer.
        expect($this->analysis->directEnumFqcns)->toContain(Role::class);
    });
});

describe('ResourceAstAnalyzer with SpreadWithGuardDoubleClosureReturnResource (union return types)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(SpreadWithGuardDoubleClosureReturnResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('customer closure produces a union of two object shapes plus null', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        expect($customer)->not->toBeNull()
            ->and($customer['type'])->toContain('|')
            ->and($customer['type'])->toEndWith('| null');
    });

    test('first object shape contains the premium-path keys', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // The premium path has 'initials' but NOT 'name_titled' or 'morph'
        expect($customer['type'])->toContain('initials');
    });

    test('second object shape contains the default-path keys', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // The default path has 'name_titled' and 'morph' but NOT 'initials'
        expect($customer['type'])->toContain('name_titled')
            ->and($customer['type'])->toContain('morph');
    });

    test('both shapes share common keys with resolved types', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        // Both branches include name, email, phone, avatar, role, is_premium
        expect($customer['type'])->toContain('name: string')
            ->and($customer['type'])->toContain('email: string')
            ->and($customer['type'])->toContain('is_premium: boolean');
    });

    test('customer is marked as optional from whenLoaded', function () {
        $customer = collect($this->analysis->properties)->firstWhere('name', 'customer');

        expect($customer)->not->toBeNull()
            ->and($customer['optional'])->toBeTrue();
    });

    test('model attributes from parent::toArray spread are still present', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('total')
            ->and($names)->toContain('customer');
    });

    test('enum FQCNs from both union branches are propagated', function () {
        // role is cast to Role::class and appears in both branches
        expect($this->analysis->directEnumFqcns)->toContain(Role::class);
    });
});

describe('ResourceAstAnalyzer with ClosureControlFlowResource (collectReturnExpressions control flow)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ClosureControlFlowResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('resolves closure with if/elseif/else branches into union type', function () {
        $buyerInfo = collect($this->analysis->properties)->firstWhere('name', 'buyer_info');

        expect($buyerInfo)->not->toBeNull()
            ->and($buyerInfo['type'])->toContain('role')
            ->and($buyerInfo['type'])->toContain('name');
    });

    test('resolves closure with switch cases into union type', function () {
        $statusLabel = collect($this->analysis->properties)->firstWhere('name', 'status_label');

        expect($statusLabel)->not->toBeNull()
            ->and($statusLabel['type'])->toContain('label');
    });

    test('resolves closure with try/catch/finally — all numeric branches deduplicate to single shape', function () {
        $safeTotal = collect($this->analysis->properties)->firstWhere('name', 'safe_total');

        expect($safeTotal)->not->toBeNull()
            ->and($safeTotal['type'])->toBe('{ amount: number }')
            ->and($safeTotal['optional'])->toBeTrue();
    });

    test('resolves closure with foreach — null literal in array value becomes null type not unknown', function () {
        $tags = collect($this->analysis->properties)->firstWhere('name', 'tags');

        expect($tags)->not->toBeNull()
            ->and($tags['type'])->toBe('{ first_item: string } | { first_item: null }')
            ->and($tags['optional'])->toBeTrue();
    });

    test('resolves closure with do-while loop', function () {
        $retryResult = collect($this->analysis->properties)->firstWhere('name', 'retry_result');

        expect($retryResult)->not->toBeNull()
            ->and($retryResult['type'])->toContain('attempted');
    });

    test('all top-level properties are present', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('buyer_info')
            ->and($names)->toContain('status_label')
            ->and($names)->toContain('safe_total')
            ->and($names)->toContain('tags')
            ->and($names)->toContain('retry_result');
    });
});

describe('ResourceAstAnalyzer with MergeClosureResource (a merge closure\'s returns as branches)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(MergeClosureResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('merge with closure resolves to the data array, not the guard clause', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('user_name')
            ->and($names)->toContain('user_email');
    });

    test('explicit properties alongside merge closure are present', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id');
    });

    // Laravel merges nothing for the guard's `[]`, so the keys the other branch sets can be missing from the response.
    test('a return [] guard leaves the keys the other branch sets optional', function () {
        $props = collect($this->analysis->properties)->keyBy('name');

        expect($props['user_name']['type'])->toBe('string')
            ->and($props['user_name']['optional'])->toBeTrue()
            ->and($props['user_email']['type'])->toBe('string')
            ->and($props['user_email']['optional'])->toBeTrue()
            ->and($props['id']['optional'])->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// mergeWhen()/mergeUnless() merge their default when the condition fails — MergeDefaultResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with MergeDefaultResource — a merge default is a branch of its own', function () {
    beforeEach(function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(MergeDefaultResource::class), Order::class);
        $this->props = collect($analyzer->analyze()->properties)->keyBy('name');
    });

    it('publishes a key both sides set as required, typed with both sides\' types', function (string $key, string $type) {
        expect($this->props[$key]['type'])->toBe($type)
            ->and($this->props[$key]['optional'])->toBeFalse();
    })->with([
        'an array default' => ['state', 'string | number'],
        'a closure default' => ['cancelled', 'boolean'],
        'a named default' => ['note_text', 'string | null'],
        'both sides set it, the default untypable' => ['k', 'string'],
        'both sides set it, the value null and the default untypable' => ['null_total', 'null'],
    ]);

    it('publishes a key only one side sets as optional', function (string $key, string $type) {
        expect($this->props[$key]['type'])->toBe($type)
            ->and($this->props[$key]['optional'])->toBeTrue();
    })->with([
        'the value only' => ['paid_by', 'number'],
        'an array default only' => ['awaiting_payment', 'boolean'],
        'a closure default only' => ['open_since', 'string | null'],
        'a default closure that can return []' => ['owner_id', 'number'],
        'no default' => ['subtotal_label', 'string'],
    ]);
});

// A side read as no array merges no key it knows, as the MissingValue an omitted default leaves; the model and a
// helper call merge their keys, as a closure returning them would.
it('reads the model and a helper call as merge sides, and a side read as no array as an empty branch', function () {
    $analyzer = new ResourceAstAnalyzer(new ReflectionClass(MergeUnreadableDefaultResource::class), Post::class);
    $props = collect($analyzer->analyze()->properties)->keyBy('name');

    expect($props->map(fn (array $p): string => ($p['optional'] ? '?' : '').$p['type'])->all())->toMatchArray([
        'id' => 'number',
        'null_default' => '?string',
        'call_default' => 'string',
        'title' => '?string',
        'default_only' => '?number',
        'spread_default' => 'string | number',
        'needs_arg_default' => '?string',
    ]);
});

test('a merge closure that returns a variable it builds merges the variable\'s keys', function () {
    $analyzer = new ResourceAstAnalyzer(new ReflectionClass(MergeVariableClosureResource::class), Order::class);
    $props = collect($analyzer->analyze()->properties)->keyBy('name');

    expect($props['merged_a'])->toMatchArray(['type' => 'number', 'optional' => false])
        ->and($props['merged_b'])->toMatchArray(['type' => 'string', 'optional' => false]);
});

// The returned variable is a branch like a literal, and one the walk cannot read completely proves no key absent. A
// publish reads it where it is returned instead, so a key only it sets is optional; a read outside one skips it.
test('a merge closure\'s variable branch sits beside a return [] guard, and a partly read one adds its keys optional', function () {
    $analyzer = new ResourceAstAnalyzer(new ReflectionClass(MergeVariableClosureResource::class), Order::class);
    $props = collect($analyzer->analyze()->properties)->keyBy('name');
    $published = new ResourceTransformer(MergeVariableClosureResource::class)->properties;

    expect($props['guarded'])->toMatchArray(['type' => 'boolean', 'optional' => true])
        ->and($props['literal'])->toMatchArray(['type' => 'number', 'optional' => false])
        ->and($props)->not->toHaveKey('appended')
        ->and($published['appended'])->toMatchArray(['type' => 'number', 'optional' => true])
        ->and($published['literal'])->toMatchArray(['type' => 'number', 'optional' => false]);
});

describe('ResourceAstAnalyzer with ControlFlowReturnResource (union multiple return branches)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ControlFlowReturnResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('includes properties from all if/elseif/else branches', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('archived')
            ->and($names)->toContain('draft')
            ->and($names)->toContain('total')
            ->and($names)->toContain('status');
    });

    test('property in all branches is required', function () {
        $id = collect($this->analysis->properties)->firstWhere('name', 'id');

        expect($id['optional'])->toBeFalse();
    });

    test('properties in only some branches are optional', function () {
        $archived = collect($this->analysis->properties)->firstWhere('name', 'archived');
        $draft = collect($this->analysis->properties)->firstWhere('name', 'draft');
        $total = collect($this->analysis->properties)->firstWhere('name', 'total');
        $status = collect($this->analysis->properties)->firstWhere('name', 'status');

        expect($archived['optional'])->toBeTrue()
            ->and($draft['optional'])->toBeTrue()
            ->and($total['optional'])->toBeTrue()
            ->and($status['optional'])->toBeTrue();
    });

    test('resolved types default to unknown at AST level', function () {
        $props = collect($this->analysis->properties);

        expect($props->firstWhere('name', 'id')['type'])->toBe('number')
            ->and($props->firstWhere('name', 'archived')['type'])->toBe('boolean')
            ->and($props->firstWhere('name', 'draft')['type'])->toBe('boolean')
            ->and($props->firstWhere('name', 'total')['type'])->toBe('string')
            ->and($props->firstWhere('name', 'status')['type'])->toBe('OrderStatusType');
    });

    test('mergeReturnBranches carries an enum referenced only inside an inline array literal', function () {
        expect($this->analysis->inlineEnumResourceFqcns)->toHaveKey('inline_enum_branch')
            ->and($this->analysis->inlineEnumResourceFqcns['inline_enum_branch'])->toContain(PaymentMethod::class);
    });
});

describe('ResourceAstAnalyzer with GuardedCollectionSpreadResource (index signature across branches)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(GuardedCollectionSpreadResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('an index signature missing from a guard-clause branch is never optional', function () {
        $indexSignature = collect($this->analysis->properties)->firstWhere('name', '[key: number]');

        expect($indexSignature)->not->toBeNull()
            ->and($indexSignature['optional'])->toBeFalse();
    });

    test('a normally-named property missing from a branch is still optional', function () {
        $archived = collect($this->analysis->properties)->firstWhere('name', 'archived');

        expect($archived['optional'])->toBeTrue();
    });

    test('a property present in every branch stays required', function () {
        $id = collect($this->analysis->properties)->firstWhere('name', 'id');

        expect($id['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer with LoopReturnResource (loop returns)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(LoopReturnResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('collects return arrays from inside loop bodies and unions with fallback', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('first_item_name')
            ->and($names)->toContain('total');
    });

    test('branch-specific properties from loop are optional', function () {
        $firstName = collect($this->analysis->properties)->firstWhere('name', 'first_item_name');
        $total = collect($this->analysis->properties)->firstWhere('name', 'total');

        expect($firstName['optional'])->toBeTrue()
            ->and($total['optional'])->toBeTrue();
    });

    test('property in all branches from loop is required', function () {
        $id = collect($this->analysis->properties)->firstWhere('name', 'id');

        expect($id['optional'])->toBeFalse();
    });

    test('resolved types are correct for each property', function () {
        $props = collect($this->analysis->properties);

        expect($props->firstWhere('name', 'id')['type'])->toBe('number')
            ->and($props->firstWhere('name', 'first_item_name')['type'])->toBe('string')
            ->and($props->firstWhere('name', 'total')['type'])->toBe('string');
    });
});

describe('ResourceAstAnalyzer with ClosureUnionMetadataResource (closure union FQCNs)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ClosureUnionMetadataResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('enum FQCNs from closure union branches are propagated', function () {
        expect($this->analysis->directEnumFqcns)->toContain(OrderStatus::class);
    });

    test('resource FQCNs from closure union branches are propagated', function () {
        expect(array_values($this->analysis->nestedResources))
            ->toContain(TagResource::class);
    });

    test('related model method call inside whenLoaded closure resolves type', function () {
        $userTitled = collect($this->analysis->properties)->firstWhere('name', 'user_titled');

        expect($userTitled)->not->toBeNull()
            ->and($userTitled['type'])->toBe('string');
    });

    test('all top-level properties are present', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('status_or_null')
            ->and($names)->toContain('nested_or_null')
            ->and($names)->toContain('user_titled')
            ->and($names)->toContain('detail_or_null')
            ->and($names)->toContain('items_or_null');
    });
});

describe('ResourceAstAnalyzer with InlineArrayFqcnResource (inline array embedded FQCNs)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(InlineArrayFqcnResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('resource FQCNs from inline arrays in closures are propagated', function () {
        expect(array_values($this->analysis->nestedResources))
            ->toContain(AddressResource::class);
    });

    test('payload property is present and optional', function () {
        $payload = collect($this->analysis->properties)->firstWhere('name', 'payload');

        expect($payload)->not->toBeNull()
            ->and($payload['optional'])->toBeTrue();
    });

    test('the inline-array reference names the interface AddressResource is published as', function () {
        $payload = collect($this->analysis->properties)->firstWhere('name', 'payload');

        // AddressResource carries #[TsResource(name: 'Address')], so the reference must agree with
        // the published interface name; the class basename would name a type nothing declares.
        $published = (new ResourceTransformer(AddressResource::class))->resourceName;

        expect($published)->toBe('Address')
            ->and($payload['type'])->toContain("address: {$published};")
            ->and($payload['type'])->not->toContain('AddressResource');
    });
});

describe('ResourceAstAnalyzer with MergeMultiBranchClosureResource (multi-return merge closure)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(MergeMultiBranchClosureResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    test('includes properties from all merge closure branches', function () {
        $names = array_column($this->analysis->properties, 'name');

        expect($names)->toContain('id')
            ->and($names)->toContain('archived_at')
            ->and($names)->toContain('total')
            ->and($names)->toContain('currency');
    });

    test('merge closure branch-specific properties are optional', function () {
        $archivedAt = collect($this->analysis->properties)->firstWhere('name', 'archived_at');
        $total = collect($this->analysis->properties)->firstWhere('name', 'total');
        $currency = collect($this->analysis->properties)->firstWhere('name', 'currency');

        expect($archivedAt['optional'])->toBeTrue()
            ->and($total['optional'])->toBeTrue()
            ->and($currency['optional'])->toBeTrue();
    });

    test('explicit property outside merge closure is required', function () {
        $id = collect($this->analysis->properties)->firstWhere('name', 'id');

        expect($id['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer with CommentResource — nullsafe chains and closure annotation', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(CommentResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Comment::class))->analyze();
    });

    // closure return-type annotation ──────────────────────────────

    test('body resolution wins over annotation — user_name is string not nullable', function () {
        // `fn (): ?string => $this->user->name` — body resolves to string; annotation is only a fallback
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_name');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeTrue();
    });

    test('non-nullsafe chain traversal — user_email resolves to string via body', function () {
        // `fn (): ?string => $this->resource->user->email` — the chain body wins over the ?string annotation.
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_email');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeTrue();
    });

    test('annotation fallback fires when body is a FuncCall — user_email_annotated is string|null', function () {
        // `fn (): ?string => json_decode(...)` — json_decode() returns mixed, so the ?string annotation applies.
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_email_annotated');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('no annotation and unresolvable body — unresolvable_status is unknown', function () {
        // `fn () => json_decode(...)` — json_decode() returns mixed and there is no return annotation.
        $prop = collect($this->analysis->properties)->firstWhere('name', 'unresolvable_status');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('unknown')
            ->and($prop['optional'])->toBeTrue();
    });

    test('enum annotation fallback resolves type and FQCN — resolvable_status is StatusType', function () {
        // `fn (): Status => json_decode(...)` — the unresolvable body falls back to the Status annotation.
        $prop = collect($this->analysis->properties)->firstWhere('name', 'resolvable_status');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('StatusType')
            ->and($prop['optional'])->toBeTrue()
            ->and($this->analysis->directEnumFqcns['resolvable_status'])->toBe('Workbench\\App\\Enums\\Status');
    });

    // nullsafe chains inside whenLoaded closures ──────────────────

    test('nullsafe chain in closure skips proxy step — user_name_nullable is string|null', function () {
        // `fn (): ?string => $this->user?->name` — proxy $this->user is skipped; resolves name on User
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_name_nullable');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('nullsafe chain in closure skips resource wrapper and proxy — user_email_nullable is string|null', function () {
        // `fn (): ?string => $this->resource->user?->email` — skips resource and proxy; resolves email on User
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_email_nullable');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    // top-level nullsafe chains ───────────────────────────────────

    test('top-level single-hop nullsafe enum — user_role is RoleType|null', function () {
        // `$this->user?->role` — relation user traversed; role resolved via enum cast
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_role');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('RoleType | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('top-level single-hop nullsafe enum — directEnumFqcn set for user_role', function () {
        expect($this->analysis->directEnumFqcns)->toHaveKey('user_role')
            ->and($this->analysis->directEnumFqcns['user_role'])->toBe(Role::class);
    });

    test('top-level nullsafe skips resource wrapper — user_profile is Profile|null', function () {
        // `$this->resource->user?->profile` — resource wrapper skipped; user relation traversed; profile is relation
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_profile');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('Profile | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('top-level nullsafe skips resource wrapper — modelFqcn set for user_profile', function () {
        expect($this->analysis->modelFqcns)->toHaveKey('user_profile')
            ->and($this->analysis->modelFqcns['user_profile'])->toBe(Profile::class);
    });

    test('top-level multi-hop nullsafe attribute — user_profile_bio is string|null', function () {
        // `$this->user?->profile?->bio` — user relation, then profile relation, then bio attribute
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_profile_bio');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('top-level multi-hop nullsafe attribute — user_profile_avatar_url is string|null', function () {
        // `$this->resource->user?->profile?->avatar_url` — skips resource; user→profile→avatar_url
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_profile_avatar_url');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeFalse();
    });

    // plain and nullsafe chain traversal inside whenLoaded — $this->post —————————

    test('plain chain in whenLoaded closure — post_title resolves to string', function () {
        // `fn () => $this->post->title` — the chain starts at the resource's model, inside the closure too.
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_title');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeTrue();
    });

    test('nullsafe chain in whenLoaded closure — post_content is string|null', function () {
        // `fn () => $this->post?->content` — proxy step skipped; ?-> appends | null
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_content');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('nullsafe accessor in whenLoaded closure — post_title_display is string|null', function () {
        // `fn () => $this->post?->title_display` — proxy step skipped; accessor returns string|null
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_title_display');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('mixed chain in whenLoaded closure — post_author is string|null', function () {
        // `fn () => $this->post->author?->name` — proxy step skipped; traverses author relation then resolves name
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_author');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    // same chains via $this->resource ———————————————————————

    test('resource wrapper skipped — post_resource_title resolves to string', function () {
        // `fn () => $this->resource->post->title` — resource wrapper and proxy step skipped
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_resource_title');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeTrue();
    });

    test('resource wrapper skipped — post_resource_content is string|null', function () {
        // `fn () => $this->resource?->post?->content` — resource wrapper and proxy step skipped
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_resource_content');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('resource wrapper skipped — post_resource_title_display is string|null', function () {
        // `fn () => $this->resource->post?->title_display` — resource wrapper and proxy step skipped
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_resource_title_display');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('resource wrapper skipped — post_resource_author is string|null', function () {
        // `fn () => $this->resource->post->author?->name` — resource wrapper and proxy step skipped
        $prop = collect($this->analysis->properties)->firstWhere('name', 'post_resource_author');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    // $this->resource chains match $this-> chains ———————————————

    test('resource-wrapped chains resolve identically to direct chains', function () {
        $props = collect($this->analysis->properties)->keyBy('name');

        expect($props['post_resource_title']['type'])->toBe($props['post_title']['type'])
            ->and($props['post_resource_content']['type'])->toBe($props['post_content']['type'])
            ->and($props['post_resource_title_display']['type'])->toBe($props['post_title_display']['type'])
            ->and($props['post_resource_author']['type'])->toBe($props['post_author']['type']);
    });
});

describe('ResourceAstAnalyzer with ToArrayCastsResource — #[TsCasts] on toArray() method', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ToArrayCastsResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, User::class))->analyze();
    });

    test('overrides existing property type — role becomes string', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'role');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeFalse();
    });

    test('overrides type and sets optional flag — email becomes string|null and optional', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'email');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('injects property not present in return array — injected_field added', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'injected_field');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('Record<string, unknown>')
            ->and($prop['optional'])->toBeFalse();
    });

    test('registers custom import from method-level TsCasts', function () {
        expect($this->analysis->customImports)->toHaveKey('@/types/geo')
            ->and($this->analysis->customImports['@/types/geo'])->toContain('GeoPoint');
    });

    test('unoverridden properties remain unaffected — id is number - name is string', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'id');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('number');

        $prop = collect($this->analysis->properties)->firstWhere('name', 'name');
        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string');
    });
});

describe('ResourceAstAnalyzer with PostCollection (#[Collects] attribute, no toArray)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(PostCollection::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection))->analyze();
    });

    test('produces data property with PostResource[] type', function () {
        $data = collect($this->analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('PostResource[]')
            ->and($data['optional'])->toBeFalse();
    });

    test('tracks PostResource FQCN in nestedResources under data key', function () {
        expect($this->analysis->nestedResources)
            ->toHaveKey('data')
            ->and($this->analysis->nestedResources['data'])->toBe(PostResource::class);
    });

    test('flatTypeAlias is null (collection wraps data in key)', function () {
        expect($this->analysis->flatTypeAlias)->toBeNull();
    });
});

describe('ResourceAstAnalyzer with PostFlatCollection ($wrap = null, no toArray)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(PostFlatCollection::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection))->analyze();
    });

    test('has flatTypeAlias set to PostResource[]', function () {
        expect($this->analysis->flatTypeAlias)->toBe('PostResource[]');
    })->skip(fn () => ! version_compare(app()->version(), '13', '>='));

    test('has flatTypeAliasFqcn pointing to PostResource', function () {
        expect($this->analysis->flatTypeAliasFqcn)->toBe(PostResource::class);
    })->skip(fn () => ! version_compare(app()->version(), '13', '>='));

    test('has no properties (type alias skips interface shape)', function () {
        expect($this->analysis->properties)->toBeEmpty();
    });
});

it('honours an inherited $wrap = null on a body-less collection', function () {
    $analysis = resolve(AstEngine::class)->analyzeMethod(PostUnwrappedCollection::class, 'toArray', Post::class);

    expect($analysis->flatTypeAlias)->toBe('PostResource[]');
});

// Laravel's collects() reads #[Collects], $collects and the naming convention off static::class, so a body-less
// collection stacked on another collects what it names itself, under the $wrap it inherits.
it('collects a stacked body-less collection\'s own $collects under its inherited wrap', function () {
    $analysis = (new ResourceAstAnalyzer(new ReflectionClass(HandoverDigestCollection::class)))->analyze();

    expect($analysis->properties)->toHaveCount(1)
        ->and($analysis->properties[0]['name'])->toBe('handovers')
        ->and($analysis->properties[0]['type'])->toBe('HandoverSummaryResource[]')
        ->and($analysis->nestedResources)->toBe(['handovers' => HandoverSummaryResource::class]);
});

it('lets an inherited $collects outrank the naming convention on a stacked collection', function () {
    // Non-vacuous: the convention's own candidate exists, so only the inherited $collects explains the result.
    expect(class_exists(HandoverRosterResource::class))->toBeTrue();

    $analysis = (new ResourceAstAnalyzer(new ReflectionClass(HandoverRosterCollection::class)))->analyze();

    expect($analysis->properties[0]['type'])->toBe('HandoverResource[]');
});

it('collects a stacked collection\'s own #[Collects] over the $collects it inherits', function () {
    $analysis = (new ResourceAstAnalyzer(new ReflectionClass(StackedAttributeDigestCollection::class)))->analyze();

    expect($analysis->properties[0]['type'])->toBe('HandoverSummaryResource[]');
})->skip(fn () => ! version_compare(app()->version(), '13', '>='));

// Laravel collects raw models here, so the element is the model the parent's resource is backed by.
it('publishes the raw models of the parent\'s resource when a stacked collection names none itself', function () {
    $analysis = (new ResourceAstAnalyzer(new ReflectionClass(StackedUnnamedCollection::class)))->analyze();

    expect($analysis->properties[0]['type'])->toBe('Supplier[]')
        ->and($analysis->modelFqcns)->toBe(['data' => Supplier::class]);
});

it('honours a stacked collection\'s own $wrap = null over the wrap it inherits', function () {
    $analysis = (new ResourceAstAnalyzer(new ReflectionClass(StackedUnwrappedCollection::class)))->analyze();

    expect($analysis->flatTypeAlias)->toBe('HandoverResource[]')
        ->and($analysis->properties)->toBeEmpty();
});

it('delegates a body-less collection for toArray() alone', function () {
    $analyzer = new ResourceAstAnalyzer(new ReflectionClass(HandoverDigestCollection::class), methodName: 'jsonSerialize');

    expect($analyzer->analyze()->properties)->toBeEmpty();
});

// Each collects a resource, so reaching the delegation instead of the trait's body would publish a `data` key.
it('reads a collection\'s toArray() a trait in another file supplies, not its delegation', function (string $class) {
    $props = collect((new ResourceAstAnalyzer(new ReflectionClass($class)))->analyze()->properties)->keyBy('name');

    expect($props)->toHaveKey('label')->not->toHaveKey('data')
        ->and($props['label'])->toMatchArray(['type' => 'string', 'optional' => false]);
})->with([
    'the trait user' => [TraitShapedCollection::class],
    'a body-less child of the trait user' => [TraitShapedChildCollection::class],
]);

describe('ResourceAstAnalyzer with PreserveKeysCollection (#[PreserveKeys] attribute)', function () {
    test('emits a keyed record for a collection carrying #[PreserveKeys]', function () {
        $reflection = new ReflectionClass(PreserveKeysCollection::class);
        $analysis = (new ResourceAstAnalyzer($reflection))->analyze();

        $data = collect($analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('Record<string, TeamResource>');
    })->skip(
        ! class_exists('Illuminate\Http\Resources\Attributes\PreserveKeys'),
        'PreserveKeys attribute requires Laravel 13+',
    );
});

describe('ResourceAstAnalyzer with PreserveKeysPropertyCollection ($preserveKeys property)', function () {
    test('emits a keyed record for a collection setting $preserveKeys', function () {
        $reflection = new ReflectionClass(PreserveKeysPropertyCollection::class);
        $analysis = (new ResourceAstAnalyzer($reflection))->analyze();

        $data = collect($analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('Record<string, TeamResource>');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// TernaryResource — ternary operator support
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer ternary operator — enum branches', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(TernaryResource::class);
        $this->analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $this->analysis = $this->analyzer->analyze();
    });

    test('EnumResource::make vs null resolves to its AsEnum type | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('EnumResource::make vs null queues the const its type spells', function () {
        expect($this->analysis->wrapConstFqcns('status_or_null'))->toBe([Status::class]);
    });

    test('EnumResource::make vs EnumResource::make (same) resolves to one AsEnum type', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_or_status');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeFalse();
    });

    test('EnumResource::make vs EnumResource::make (same) queues one const for its one token', function () {
        expect($this->analysis->wrapConstFqcns('status_or_status'))->toBe([Status::class]);
    });

    test('EnumResource::make vs EnumResource::make (different) resolves to union', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_or_visibility');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status> | AsEnum<typeof Visibility> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('EnumResource::make vs EnumResource::make (different) queues each const in token order', function () {
        expect($this->analysis->wrapConstFqcns('status_or_visibility'))->toBe([Status::class, Visibility::class]);
    });

    test('EnumResource::make vs $this->prop (same enum) resolves to the wrap beside the read', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_resource_or_type');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status> | StatusType')
            ->and($prop['optional'])->toBeFalse();
    });

    test('EnumResource::make vs $this->prop (same enum) queues the const and the read\'s type apart', function () {
        expect($this->analysis->wrapConstFqcns('status_resource_or_type'))->toBe([Status::class])
            ->and($this->analysis->readEnumFqcns('status_resource_or_type'))->toBe([Status::class])
            ->and($this->analysis->wrappedEnumFqcns('status_resource_or_type'))->toBe([Status::class]);
    });
});

describe('ResourceAstAnalyzer ternary operator — resource branches', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(TernaryResource::class);
        $this->analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $this->analysis = $this->analyzer->analyze();
    });

    test('Resource::make vs null resolves to CategoryResource | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'category_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('Resource::make vs Resource::make (same) resolves to CategoryResource', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'category_or_category');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('Resource::make vs Resource::make (different) resolves to union type', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'category_or_user');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toContain('CategoryResource')
            ->and($prop['type'])->toContain('UserResource')
            ->and($prop['optional'])->toBeFalse();
    });

    test('new Resource() vs null resolves to ImageResource | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'image_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('ImageResource | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('Resource::collection vs null resolves to CommentResource[] | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'comments_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CommentResource[] | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('Resource::collection vs Resource::collection (same) resolves to CommentResource[]', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'comments_or_comments');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CommentResource[]')
            ->and($prop['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer ternary operator — scalar branches', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(TernaryResource::class);
        $this->analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $this->analysis = $this->analyzer->analyze();
    });

    test('string property vs null resolves to string | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'title_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('number property vs null resolves to number | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'word_count_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('number | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('string literal vs string literal resolves to string', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'pin_label');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeFalse();
    });

    test('Elvis operator with string fallback resolves to string', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'title_fallback');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeFalse();
    });
});

describe('ResourceAstAnalyzer ternary operator — conditional / closure contexts', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(TernaryResource::class);
        $this->analyzer = new ResourceAstAnalyzer($reflection, Post::class);
        $this->analysis = $this->analyzer->analyze();
    });

    test('ternary inside whenLoaded closure is optional', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'category_when_loaded_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toContain('CategoryResource')
            ->and($prop['optional'])->toBeTrue();
    });

    test('ternary using $this->resource accessor resolves to CategoryResource | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'category_resource_or_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('CategoryResource | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('nested ternary resolves to string | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'nested_ternary_label');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// conditional closure param type resolution
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ConditionalParamEnumResource — issue #38 enum param binding', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ConditionalParamEnumResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    // $this->when($this->status, fn ($status) => ...) — $status binds to $this->status, an OrderStatus enum.
    test('when() param → EnumResource::make($status) resolves to OrderStatusType not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_resource');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof OrderStatus>')
            ->and($prop['optional'])->toBeTrue();
    });

    // $this->when($this->status, fn ($status) => $status) — the enum is returned bare.
    test('when() param → bare $status return resolves to OrderStatusType not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_bare');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('OrderStatusType')
            ->and($prop['optional'])->toBeTrue();
    });

    // $this->when($this->currency, fn ($currency) => ...) — $currency is the Currency enum on Order.
    test('when() param → EnumResource::make($currency) resolves to CurrencyType not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'currency_resource');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Currency>')
            ->and($prop['optional'])->toBeTrue();
    });

    // $this->whenLoaded('user', fn ($user) => ...) — $user is the User relation; $user->role is the nullable Role enum.
    test('whenLoaded() param → EnumResource::make($user->role) resolves to RoleType | null not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'user_role');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Role> | null')
            ->and($prop['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with ConditionalParamMappedResource — issue #38 map() param binding', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ConditionalParamMappedResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    // Outer param $items binds to the items collection; the inner typed param $item to OrderItem.
    test('whenLoaded() param → items->map() with typed inner closure resolves to array shape not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'items_mapped');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ id: number; name: string; quantity: number }[]')
            ->and($prop['optional'])->toBeTrue();
    });

    test('whenLoaded() param → items->map() with price fields resolves to array shape not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'items_priced');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ id: number; sku: string; unit_price: string; total_price: string }[]')
            ->and($prop['optional'])->toBeTrue();
    });

    test('whenLoaded() param → items->pluck() resolves to non-unknown type', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'item_names');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string[]')
            ->and($prop['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with ConditionalParamArrayResource — issue #38 coalesce resolution', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ConditionalParamArrayResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    // fn () => $this->notes ?? 'none' — notes is string|null and ?? strips the null.
    test('when() with coalesce (??) resolves to string not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'notes_or_default');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeTrue();
    });

    // whenNull($this->notes, fn () => 'no notes') — the success arm proves the value null, and the
    // default is a genuine explicit default, so the key is required and unions null with the arrow fn's
    // string return.
    test('whenNull() arrow fn → unions null with the string default, required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'notes_when_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | null')
            ->and($prop['optional'])->toBeFalse();
    });

    // flagged_notes_present: top-level null stripped, element-level null kept, no default → optional
    test('whenNotNull() on a nested-nullable union strips only the top-level null arm', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'flagged_notes_present');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('(string | null)[]')
            ->and($prop['optional'])->toBeTrue();
    });
});

describe('ResourceAstAnalyzer with ConditionalParamFullClosureResource — issue #38 full closure params', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ConditionalParamFullClosureResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    // function ($items) { return $items->map(function (OrderItem $item) { ... }); }
    test('full closure param → items->map() with typed inner closure resolves to array shape not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'items_mapped');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ id: number; name: string; quantity: number }[]')
            ->and($prop['optional'])->toBeTrue();
    });

    // Policy pin: the default closure declares a required $status param, so value($default) invoking it
    // with zero args would throw — the arity rule excludes the default arm as unreachable before body
    // analysis runs, leaving the value arm's own type standing, correct by evidence, still required.
    test('full closure param → EnumResource::make keeps its type, still required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_resource');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('OrderStatusType')
            ->and($prop['type'])->not->toContain('unknown')
            ->and($prop['optional'])->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// whenNotNull()'s default arm is analyzed on its own, never as a callback bound to the value —
// ConditionalParamPrimitiveResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ConditionalParamPrimitiveResource — whenNotNull default-arm resolution', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ConditionalParamPrimitiveResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Order::class))->analyze();
    });

    // whenNotNull($this->notes, fn ($notes) => strlen($notes)) declares a required $notes param, but Laravel
    // invokes every conditional default via value($default) with zero arguments — an ArgumentCountError at
    // runtime. The analyzer excludes this arm as unreachable, leaving the value arm (string) standing alone.
    test('whenNotNull() default arm requiring a parameter is unreachable — string alone, required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'notes_length');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string')
            ->and($prop['optional'])->toBeFalse();
    });

    // whenNotNull($this->notes, fn ($notes = '') => strlen($notes)) — the default closure's parameter has
    // its own default, so value($default) invoking it with zero args still runs cleanly. Its arm must still
    // union in: string (from notes) | number (from strlen), required.
    test('whenNotNull() default arm with an optional parameter still invokes cleanly — string | number, required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'notes_length_or_default');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | number')
            ->and($prop['optional'])->toBeFalse();
    });

    // whenNotNull($this->notes, fn (...$args) => 1) — a variadic-only parameter accepts zero or more
    // arguments, so value($default) invoking it with zero args still runs cleanly. Its arm must still
    // union in: string (from notes) | number (from the literal), required.
    test('whenNotNull() default arm with a variadic parameter still invokes cleanly — string | number, required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'notes_length_variadic_default');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('string | number')
            ->and($prop['optional'])->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// whenNotNull()/whenNull() default-argument handling — ConditionalDefaultsResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ConditionalDefaultsResource — whenNotNull/whenNull default argument', function () {
    it('types whenNotNull from the value argument with null stripped', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['not_null_no_default']['type'])->toBe('string')
            ->and($props['not_null_no_default']['optional'])->toBeTrue();
    });

    it('unions the default arm into whenNotNull and makes it required', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['not_null_with_default']['type'])->toBe('string | number')
            ->and($props['not_null_with_default']['optional'])->toBeFalse();
    });

    it('collapses a same-typed default to a single type', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['not_null_same_type_default']['type'])->toBe('string')
            ->and($props['not_null_same_type_default']['optional'])->toBeFalse();
    });

    // explicitDefault() contract — pinned per brief: position is the only signal, since Laravel
    // distinguishes an omitted argument from an explicitly-passed `null` via func_num_args(), not `=== null`.
    it('treats an explicit null at the default position as a real default', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['not_null_explicit_null_default']['type'])->toBe('string | null')
            ->and($props['not_null_explicit_null_default']['optional'])->toBeFalse();
    });

    // Laravel's func_num_args() counts `default: 0` as a second argument, so a named default is a real
    // default: it unions in and makes the key required, exactly like the positional form above.
    it('reads a named default argument as a real default, required and unioned', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['not_null_named_default']['type'])->toBe('string | number')
            ->and($props['not_null_named_default']['optional'])->toBeFalse();
    });

    // func_num_args() counts each item a literal spread passes, so one at the default position is a real default.
    it('reads a literal spread default argument by its items, required and unioned', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['not_null_spread_default']['type'])->toBe('string | number')
            ->and($props['not_null_spread_default']['optional'])->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Conditional-family default argument makes the property required — ConditionalDefaultsResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ConditionalDefaultsResource — explicit default makes conditional required', function () {
    it('makes a conditional required when an explicit default is passed', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['when_no_default']['optional'])->toBeTrue()
            ->and($props['when_with_default']['optional'])->toBeFalse()
            ->and($props['has_with_default']['optional'])->toBeFalse()
            ->and($props['has_with_null']['optional'])->toBeFalse()
            ->and($props['counted_with_default']['optional'])->toBeFalse();
    });

    // The explicit `null` is what makes this discriminating twice over: it must count as a real default
    // (required, not optional), and its own `null` must reach the type — emitting a bare `User` would let a
    // consumer dereference the very null Laravel returns when the relation is not loaded.
    it('treats an explicit null default as a real default and unions its null in', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['loaded_with_default']['optional'])->toBeFalse()
            ->and($props['loaded_with_default']['type'])->toBe('User | null');
    });

    // A same-typed default can't distinguish real union logic from a no-op, since deduping collapses either
    // result back to a single member. Every default below is deliberately typed differently from its value
    // arm, so a handler that merely flipped `optional` would emit the value arm alone and redden here.
    it('unions the default arm into the emitted type across the whole conditional family', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['when_with_default']['type'])->toBe('string | number');
        expect($props['has_with_default']['type'])->toBe('string | number');
        expect($props['has_with_null']['type'])->toBe('number | null');
        expect($props['counted_with_default']['type'])->toBe('number | string');
        expect($props['aggregated_with_default']['type'])->toBe('number | string | null');
        expect($props['appended_with_default']['type'])->toBe('string | number');
        expect($props['appended_with_null']['type'])->toBe('number | null');
        expect($props['exists_with_default']['type'])->toBe('string | null');
        expect($props['unless_with_default']['type'])->toBe('string | number');
    });

    // whenAggregated's default sits at index 4 — the family's outlier index, verified against
    // ConditionallyLoadsAttributes.php. Neither of the two states alone would catch an off-by-one at this
    // index; asserting both together (rather than only the "with default" case) is what makes this
    // discriminating.
    it('makes whenAggregated required only when its index-4 default is passed', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['aggregated_no_default']['optional'])->toBeTrue()
            ->and($props['aggregated_with_default']['optional'])->toBeFalse();
    });

    // whenPivotLoaded's default sits at index 2. Its value arm is a hard-coded `unknown` that already
    // covers the default, so the union collapses back to `unknown` — narrowing to the default's `number`
    // would claim a type for a pivot value the analyzer never inspected.
    it('makes whenPivotLoaded required only when its index-2 default is passed, still unknown', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['pivot_loaded_no_default']['optional'])->toBeTrue()
            ->and($props['pivot_loaded_with_default']['optional'])->toBeFalse()
            ->and($props['pivot_loaded_with_default']['type'])->toBe('unknown');
    });

    // whenPivotLoadedAs's default sits at index 3 — one higher than whenPivotLoaded, because of its
    // leading $accessor argument. This is exactly the pair the combined `if` branch used to conflate.
    it('makes whenPivotLoadedAs required only when its index-3 default is passed', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['pivot_loaded_as_no_default']['optional'])->toBeTrue()
            ->and($props['pivot_loaded_as_with_default']['optional'])->toBeFalse()
            ->and($props['pivot_loaded_as_with_default']['type'])->toBe('unknown');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// unless()/whenAppended()/whenExistsLoaded()/transform() — previously unhandled conditionals that
// fell through to a required `unknown` before this coverage was added.
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ConditionalDefaultsResource — unless/whenAppended/whenExistsLoaded/transform', function () {
    // full_address resolves as 'string' (not 'string | null') through ModelAttributeResolver's
    // accessor-return-type inference here, same as the existing whenHas('full_address', ...) coverage —
    // #[TsCasts]'s 'string | null' declaration governs the model's own generated interface, not this path.
    it('types unless like when, and never as a required unknown', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['unless_no_default']['type'])->toBe('string')
            ->and($props['unless_no_default']['optional'])->toBeTrue();

        expect($props['unless_with_default']['optional'])->toBeFalse();
    });

    it('types whenAppended from the named attribute', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['appended_no_default']['type'])->toBe('string')
            ->and($props['appended_no_default']['optional'])->toBeTrue()
            ->and($props['appended_with_default']['optional'])->toBeFalse()
            ->and($props['appended_with_null']['optional'])->toBeFalse();
    });

    it('types whenExistsLoaded as a boolean-ish existence flag', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['exists_no_default']['optional'])->toBeTrue()
            ->and($props['exists_no_default']['type'])->not->toBe('unknown')
            ->and($props['exists_with_default']['optional'])->toBeFalse();
    });

    // transform()'s default sits at index 2, and types from the callback's return, not $value's — the
    // callback here returns boolean while $value (full_address) resolves as string, so a wrong
    // implementation would leak string through instead.
    it('types transform from the callback return and unions a differently-typed default', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['transform_no_default']['type'])->toBe('boolean')
            ->and($props['transform_no_default']['optional'])->toBeTrue();

        expect($props['transform_with_default']['type'])->toBe('boolean | number')
            ->and($props['transform_with_default']['optional'])->toBeFalse();
    });

    // transform()'s default is invoked via the global transform() helper's $default($value) — one
    // argument — unlike the rest of the family's zero-argument value($default). A one-parameter closure
    // default therefore runs cleanly and must union in, not be treated as unreachable.
    it('unions a one-parameter transform() default instead of excluding it as unreachable', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['transform_with_one_param_default']['type'])->toBe('boolean | number')
            ->and($props['transform_with_one_param_default']['optional'])->toBeFalse();
    });

    // unless/transform were absent from $conditionalMethods, the list a nested resource constructor
    // consults, so wrapping one in either emitted a required property instead of optional. StaticCall
    // (::make()) and New_ (new Resource()) take separate detection paths, so both need coverage.
    it('marks a nested resource constructor wrapping unless/transform as optional', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['unless_user_resource']['type'])->toBe('UserResource')
            ->and($props['unless_user_resource']['optional'])->toBeTrue();

        expect($props['transform_user_resource']['type'])->toBe('UserResource')
            ->and($props['transform_user_resource']['optional'])->toBeTrue();
    });

    // mergeUnless mirrors mergeWhen: array/closure argument at index 1, always optional. If the dispatch
    // string or operator were wrong, analyzeMergeExpression() would return an empty ResourceAnalysis and
    // this key would be silently missing from the output entirely — not typed 'unknown', just absent.
    it('resolves mergeUnless properties as optional, mirroring mergeWhen', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ConditionalDefaultsResource::class), Address::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props->has('merge_unless_label'))->toBeTrue()
            ->and($props['merge_unless_label']['type'])->toBe('string')
            ->and($props['merge_unless_label']['optional'])->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// ResourceWrappedEnumResource — issue #43: $this->resource->prop enum resolution
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ResourceWrappedEnumResource — issue #43 $this->resource->prop', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(ResourceWrappedEnumResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Post::class))->analyze();
    });

    // ── Direct access ──────────────────────────────────────────────────────────

    test('EnumResource::make($this->resource->status) resolves to StatusType not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_make');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeFalse();
    });

    test('new EnumResource($this->resource->status) resolves to StatusType not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_new');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeFalse();
    });

    test('EnumResource::make($this->resource->visibility) resolves to VisibilityType|null not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'visibility_make');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Visibility> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('new EnumResource($this->resource->priority) resolves to PriorityType|null not unknown', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'priority_new');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Priority> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    // ── when() ─────────────────────────────────────────────────────────────────

    test('when() pre-evaluated EnumResource::make($this->resource->status) resolves to StatusType', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_when_make');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeTrue();
    });

    test('when() arrow fn → EnumResource::make($this->resource->status) resolves to StatusType', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_when_arrow');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeTrue();
    });

    test('when() full closure → new EnumResource($this->resource->visibility) resolves to VisibilityType|null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'visibility_when_full');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Visibility> | null')
            ->and($prop['optional'])->toBeTrue();
    });

    // ── whenNotNull() ──────────────────────────────────────────────────────────
    // Each of these passes a genuine second argument, so it's a real default: the key is always
    // present (optional: false), unlike the single-arg whenNotNull() calls tested elsewhere.

    test('whenNotNull() pre-evaluated EnumResource::make($this->resource->priority) resolves to PriorityType|null, required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'priority_when_not_null_make');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('PriorityType | AsEnum<typeof Priority> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('whenNotNull() arrow fn → EnumResource::make($this->resource->status) resolves to StatusType, required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_when_not_null_arrow');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('StatusType | AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeFalse();
    });

    test('whenNotNull() full closure → new EnumResource($this->resource->visibility) resolves to VisibilityType|null, required', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'visibility_when_not_null_full');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('VisibilityType | AsEnum<typeof Visibility> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    // ── Ternary ────────────────────────────────────────────────────────────────

    test('ternary: EnumResource::make($this->resource->status) vs null resolves to StatusType | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_ternary_null');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    test('ternary: both branches same enum via $this->resource-> resolves to StatusType', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_ternary_both');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeFalse();
    });

    test('ternary: two different enum types via $this->resource-> resolves to StatusType | VisibilityType | null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'status_or_visibility_ternary');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status> | AsEnum<typeof Visibility> | null')
            ->and($prop['optional'])->toBeFalse();
    });

    // A mixed ternary (EnumResource::make() beside a direct read of the same enum) keeps both arms: the wrap spells
    // itself, so the two never print alike.
    test('mixed ternary nested in an inline array: same-shaped arms both stay named in the union', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'ternary_enums_array');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ status: AsEnum<typeof Status> | StatusType }');
    });

    // ── Inline array: enums_array (all EnumResource) ──────────────────────────

    test('inline array with only EnumResource::make() values produces AsEnum types when tolki enabled', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'enums_array');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ status: AsEnum<typeof Status>; visibility: AsEnum<typeof Visibility> | null; priority: AsEnum<typeof Priority> | null }');
    });

    test('inline array with only EnumResource::make() values produces plain types when tolki disabled', function () {
        config()->set('ts-publish.enums.use_tolki_package', false);
        $reflection = new ReflectionClass(ResourceWrappedEnumResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, Post::class))->analyze();
        $prop = collect($analysis->properties)->firstWhere('name', 'enums_array');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('{ status: StatusType; visibility: VisibilityType | null; priority: PriorityType | null }');
    });

    test('inline array with only EnumResource values records FQCNs in inlineEnumResourceFqcns', function () {
        expect($this->analysis->inlineEnumResourceFqcns)->toHaveKey('enums_array')
            ->and($this->analysis->inlineEnumResourceFqcns['enums_array'])->toContain(Status::class)
            ->and($this->analysis->inlineEnumResourceFqcns['enums_array'])->toContain(Visibility::class)
            ->and($this->analysis->inlineEnumResourceFqcns['enums_array'])->toContain(Priority::class);
    });

    // ── Inline array: mixed_enums_array (direct + EnumResource) ───────────────

    test('mixed inline array: direct $this->prop enum access produces plain type', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'mixed_enums_array');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toContain('status_type: StatusType')
            ->and($prop['type'])->toContain('visibility_type: VisibilityType | null')
            ->and($prop['type'])->toContain('priority_type: PriorityType | null');
    });

    test('mixed inline array: $this->resource->prop direct access produces plain type', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'mixed_enums_array');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toContain('status_resource_type: StatusType')
            ->and($prop['type'])->toContain('visibility_resource_type: VisibilityType | null')
            ->and($prop['type'])->toContain('priority_resource_type: PriorityType | null');
    });

    test('mixed inline array: EnumResource::make($this->resource->prop) produces AsEnum types when tolki enabled', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'mixed_enums_array');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toContain('status_enum: AsEnum<typeof Status>')
            ->and($prop['type'])->toContain('visibility_enum: AsEnum<typeof Visibility> | null')
            ->and($prop['type'])->toContain('priority_enum: AsEnum<typeof Priority> | null');
    });

    test('mixed inline array: EnumResource::make($this->resource->prop) produces plain type when tolki disabled', function () {
        config()->set('ts-publish.enums.use_tolki_package', false);
        $reflection = new ReflectionClass(ResourceWrappedEnumResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, Post::class))->analyze();
        $prop = collect($analysis->properties)->firstWhere('name', 'mixed_enums_array');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toContain('status_enum: StatusType')
            ->and($prop['type'])->not->toContain('AsEnum');
    });

    test('mixed inline array: enum resource FQCNs appear in inlineEnumResourceFqcns', function () {
        expect($this->analysis->inlineEnumResourceFqcns)->toHaveKey('mixed_enums_array')
            ->and($this->analysis->inlineEnumResourceFqcns['mixed_enums_array'])->toContain(Status::class)
            ->and($this->analysis->inlineEnumResourceFqcns['mixed_enums_array'])->toContain(Visibility::class)
            ->and($this->analysis->inlineEnumResourceFqcns['mixed_enums_array'])->toContain(Priority::class);
    });

    test('mixed inline array: direct enum FQCNs appear in inlineEnumFqcns', function () {
        expect($this->analysis->inlineEnumFqcns)->toHaveKey('mixed_enums_array')
            ->and($this->analysis->inlineEnumFqcns['mixed_enums_array'])->toContain(Status::class)
            ->and($this->analysis->inlineEnumFqcns['mixed_enums_array'])->toContain(Visibility::class)
            ->and($this->analysis->inlineEnumFqcns['mixed_enums_array'])->toContain(Priority::class);
    });

    // ── mergeWhen() ────────────────────────────────────────────────────────────

    test('mergeWhen() inline array: EnumResource::make($this->resource->status) resolves to StatusType', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'merged_status');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeTrue();
    });

    test('mergeWhen() inline array: new EnumResource($this->resource->visibility) resolves to VisibilityType|null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'merged_visibility');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Visibility> | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('mergeWhen() arrow closure array: EnumResource::make($this->resource->status) resolves to StatusType', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'deferred_status');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status>')
            ->and($prop['optional'])->toBeTrue();
    });

    test('mergeWhen() arrow closure array: new EnumResource($this->resource->priority) resolves to PriorityType|null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'deferred_priority');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Priority> | null')
            ->and($prop['optional'])->toBeTrue();
    });

    // ── whenLoaded() ───────────────────────────────────────────────────────────

    test('whenLoaded() arrow fn: EnumResource::make($this->resource->status) resolves to StatusType', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'category_status');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Status> | null')
            ->and($prop['optional'])->toBeTrue();
    });

    test('whenLoaded() full closure: new EnumResource($this->resource->visibility) resolves to VisibilityType|null', function () {
        $prop = collect($this->analysis->properties)->firstWhere('name', 'category_visibility');

        expect($prop)->not->toBeNull()
            ->and($prop['type'])->toBe('AsEnum<typeof Visibility> | null')
            ->and($prop['optional'])->toBeTrue();
    });
});

describe('boolean expression inference', function () {
    // PHP's &&/|| return a real bool, unlike JS — even as a null-guard (`$this->x && $this->x->y`),
    // so `boolean` is right for every use and no false|T union is needed.
    test('comparison and logical operators resolve to boolean', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(BooleanExprResource::class), Order::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        foreach (['is_recent', 'is_equal', 'is_large', 'both', 'negated', 'is_order', 'has_notes', 'no_notes'] as $name) {
            expect($props[$name]['type'])->toBe('boolean', "property {$name}");
            expect($props[$name]['optional'])->toBeFalse("property {$name}");
        }
    });

    test('spaceship comparison resolves to number', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(BooleanExprResource::class), Order::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['compared']['type'])->toBe('number')
            ->and($props['compared']['optional'])->toBeFalse();
    });
});

describe('TsCasts-removability regressions', function () {
    test('(float) cast resolves to number', function () {
        // Guards against a #[TsCasts] annotation being reintroduced for a plain (float) cast.
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(BooleanExprResource::class), Order::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['price_float']['type'])->toBe('number')
            ->and($props['price_float']['optional'])->toBeFalse();
    });

    test('whenLoaded closure over nullsafe relation property resolves to string | null optional', function () {
        // Guards against a #[TsCasts] annotation being reintroduced for a whenLoaded closure: the `?string`
        // annotation is inert — the type comes from resolving `$this->user?->email` on the loaded relation.
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(BooleanExprResource::class), Order::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['user_bio']['type'])->toBe('string | null')
            ->and($props['user_bio']['optional'])->toBeTrue();
    });
});

describe('static call inference', function () {
    beforeEach(function () {
        $this->props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(StaticCallResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');
    });

    test('service static call resolves declared return type', function () {
        expect($this->props['url']['type'])->toBe('string');
    });

    test('EnumResource::make with enum static method arg resolves enum type', function () {
        expect($this->props['status_badge']['type'])->toContain('Status');
    });

    test('EnumResource::make with enum const arg resolves enum type', function () {
        expect($this->props['status_const']['type'])->toContain('Status');
    });

    test('ResourceCollection::make resolves to collected resource array', function () {
        expect($this->props['items']['type'])->toBe('OrderItemResource[]');
    });

    test('static call declared to return an enum resolves via directEnumFqcn', function () {
        // Covers acceptReflectedTypeInfo()'s general-reflection branch plumbing enumFqcns[0] as directEnumFqcn.
        expect($this->props['default_status']['type'])->toContain('Status');
    });

    test('static call declared to return a Model resolves via modelFqcn', function () {
        // A single-Model classFqcns entry now dispatches through the modelFqcn slot instead of degrading.
        expect($this->props['located_order']['type'])->toBe('Order');
    });

    test('new ResourceCollection(...) resolves to collected resource array', function () {
        expect($this->props['new_items']['type'])->toBe('OrderItemResource[]');
    });

    test('static call declared to return a #[TsType]-annotated class resolves via customImports', function () {
        // #[TsType] classes register only in customImports, now carried through on the result.
        expect($this->props['menu_settings']['type'])->toBe('MenuSettingsType');
    });

    test('static call declared to return a multi-enum union resolves via embeddedEnumFqcns', function () {
        // directEnumFqcn carries a single FQCN, so a Status|Priority union dispatches through the list slot.
        expect($this->props['status_or_priority']['type'])->toContain('StatusType')
            ->and($this->props['status_or_priority']['type'])->toContain('PriorityType');
    });

    test('static call declared void/never degrades to unknown, and one declared mixed publishes what it returns', function () {
        foreach (['void_return', 'never_return'] as $name) {
            expect($this->props[$name]['type'])->toBe('unknown', "property {$name}");
        }

        // UrlService::mixedReturn() returns null, which Laravel sends.
        expect($this->props['mixed_return']['type'])->toBe('null');
    });

    test('static call declared to return an enum-plus-model union resolves via both channels', function () {
        // classFqcns and enumFqcns can both be non-empty for one TypeScriptTypeInfo (Order|Status); both
        // must dispatch off the same result (embeddedModelFqcns and embeddedEnumFqcns) rather than one
        // guard shadowing the other.
        expect($this->props['order_or_status']['type'])->toContain('Order')
            ->and($this->props['order_or_status']['type'])->toContain('StatusType');
    });

    test('static call declared to return a non-Model class still degrades to unknown', function () {
        // A return type backed by an arbitrary, non-Model class has no dispatch path for its import
        // (no published file exists for OpaqueHandle), so the whole result is still rejected.
        expect($this->props['money_value']['type'])->toBe('unknown');
    });
});

describe('vague array signature docblock shapes resolved via $this->resource->method()', function () {
    beforeEach(function () {
        $this->props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(StaticCallResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');
    });

    test('$this->resource->asAutoCompleteOption() resolves the @return array{...} shape, not unknown[]', function () {
        expect($this->props['autocomplete']['type'])->toBe('{ value: number; label: string }');
    });

    test('$this->resource->presetSummaries() resolves list<array{...}> to an object array', function () {
        expect($this->props['summaries']['type'])->toBe('{ key: string; label: string }[]');
    });
});

describe('reflected static-call types dispatch their imports', function () {
    beforeEach(function () {
        $this->analysis = new ResourceAstAnalyzer(
            new ReflectionClass(StaticCallResource::class), Order::class,
        )->analyze();
        $this->props = collect($this->analysis->properties)->keyBy('name');
    });

    test('a model return type resolves with its FQCN plumbed', function () {
        expect($this->props['located_order']['type'])->toBe('Order')
            ->and($this->analysis->modelFqcns)->toHaveKey('located_order');
    });

    test('a TsType custom import carries through', function () {
        expect($this->props['menu_settings']['type'])->toBe('MenuSettingsType')
            ->and($this->analysis->customImports)->toHaveKey('@js/types/settings');
    });

    test('an enum union resolves with both enums plumbed', function () {
        expect($this->props['status_or_priority']['type'])->toContain('StatusType')
            ->and($this->props['status_or_priority']['type'])->toContain('PriorityType')
            ->and($this->analysis->inlineEnumFqcns)->toHaveKey('status_or_priority');
    });

    test('a model|enum union resolves with both channels plumbed', function () {
        expect($this->props['order_or_status']['type'])->toContain('Order')
            ->and($this->props['order_or_status']['type'])->toContain('StatusType');
    });

    test('a DTO return type still degrades to unknown', function () {
        expect($this->props['money_value']['type'] ?? 'unknown')->toBe('unknown');
    });

    test('a TsType custom import survives a ternary merge with a null branch', function () {
        // analyzeTernary() routes through analyzeClosureUnion(), which previously propagated every
        // other FQCN channel (modelFqcn, directEnumFqcn, embedded lists) but not customImports.
        // page_meta_ternary uses a #[TsType] class distinct from the plain menu_settings property's
        // MenuSettings, so this assertion can't pass by riding on that unrelated property's import.
        expect($this->props['page_meta_ternary']['type'])->toBe('PageMetaType | null')
            ->and($this->analysis->customImports)->toHaveKey('@js/types/page-meta')
            ->and($this->analysis->customImports['@js/types/page-meta'])->toContain('PageMetaType');
    });

    test('a TsType custom import survives a coalesce merge with a discarded left branch', function () {
        // analyzeCoalesce() previously rebuilt its result from scratch, dropping every channel; the
        // left branch here degrades to unknown and is discarded, so only the right branch's import
        // may end up in the emitted file. widget_config_coalesce uses a third distinct #[TsType]
        // class so this assertion is isolated from both menu_settings and page_meta_ternary.
        expect($this->props['widget_config_coalesce']['type'])->toBe('WidgetConfigType')
            ->and($this->analysis->customImports)->toHaveKey('@js/types/widget-config')
            ->and($this->analysis->customImports['@js/types/widget-config'])->toContain('WidgetConfigType');
    });
});

describe('helper and receiver method inference', function () {
    beforeEach(function () {
        $this->props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(HelperCallResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');
    });

    test('route() helper resolves to string', function () {
        expect($this->props['route_url']['type'])->toBe('string')
            ->and($this->props['route_url']['optional'])->toBeFalse();
    });

    test('Carbon method on datetime attribute resolves to string', function () {
        expect($this->props['ship_date']['type'])->toBe('string')
            ->and($this->props['ship_date']['optional'])->toBeFalse();
    });

    test('can() resolves to boolean', function () {
        expect($this->props['can_edit']['type'])->toBe('boolean')
            ->and($this->props['can_edit']['optional'])->toBeFalse();
    });

    test('count() on a many relation resolves to number', function () {
        expect($this->props['item_total']['type'])->toBe('number')
            ->and($this->props['item_total']['optional'])->toBeFalse();
    });

    // CarbonInterval/CarbonPeriod are Stringable, but json_encode() never calls __toString().
    test('Carbon diff() returning CarbonInterval publishes the DateInterval fields json_encode() writes', function () {
        expect($this->props['diff_result']['type'])->toBe(LaravelTsPublish::CARBON_INTERVAL_OBJECT_TYPE);
    });

    test('Carbon toPeriod() returning CarbonPeriod publishes the list of date strings json_encode() writes', function () {
        expect($this->props['period_result']['type'])->toBe('string[]');
    });

    // Carbon and CarbonImmutable keep Carbon's own jsonSerialize(), which writes the ISO string.
    test('Carbon toMutable() returning Carbon resolves to string, not unknown', function () {
        expect($this->props['to_mutable']['type'])->toBe('string');
    });

    test('Carbon toImmutable() returning CarbonImmutable resolves to string, not unknown', function () {
        expect($this->props['to_immutable']['type'])->toBe('string');
    });

    // An API resource leaves `$request` out of requestVarNames (ParameterBinder::bindCall()), so `$request->user()`
    // names no receiver model.
    test('getKey() on an unbound request user stays unknown', function () {
        expect($this->props['user_key']['type'])->toBe('unknown');
    });
});

describe('local variable bindings', function () {
    beforeEach(function () {
        $this->props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(LocalVarResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');
    });

    test('assigned locals resolve through their bound expressions', function () {
        expect($this->props['label']['type'])->toBe('string')
            ->and($this->props['key']['type'])->toBe('number');
    });

    // Past the `if` that may reassign it, the variable holds the top-level default or the nested write.
    test('a variable reassigned in nested control flow reads the top-level value or the nested one past it', function () {
        $order = new Order;
        $order->forceFill(['id' => 3, 'notes' => 'Ring twice']);

        expect($this->props['shadowed']['type'])->toBe('string')
            ->and(new LocalVarResource($order)->resolve(Request::create('/'))['shadowed'])->toBe('top-level default')
            ->and(new LocalVarResource($order)->resolve(Request::create('/', 'GET', ['flag' => 1]))['shadowed'])->toBe('Ring twice');
    });

    // A closure parameter rebinds the name: it resolves against its own bound model (whenLoaded
    // relation / chain element), and must not leak that binding into a same-named outer local.
    test('a closure or arrow-function parameter shadowing an outer local binds to its own model, and the shadowed top-level local keeps its own binding', function () {
        $props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(ClosureParamShadowResource::class), Team::class))
                ->analyze()->properties,
        )->keyBy('name');

        expect($props['mapped_members']['type'])->toBe('User[]')
            ->and($props['loaded_owner']['type'])->toBe('User')
            // The shadowing closure param no longer suppresses the outer $member local's own binding.
            ->and($props['outer_member']['type'])->toBe('string')
            // Nor does a closure's write to its own same-named parameter.
            ->and($props['shadowed']['type'])->toBe('string');
    });

    // Guards the regression narrowing VariableWrites::writtenNames() alone would introduce: with no
    // scoped binding for the closure param, the outer local must stay unknown, not leak through.
    test('does not leak an outer local into a closure that shadows its name', function () {
        $props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(ShadowedClosureParamResource::class), Team::class))
                ->analyze()->properties,
        )->keyBy('name');

        expect($props['outer']['type'])->toBe('string')
            ->and($props['shadowed']['type'])->toBe('unknown');
    });

    // Order has the default int key; UuidPost covers getKey()'s string-keyed branch.
    test('getKey() resolves to string for a string-keyed model', function () {
        $props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(LocalVarResource::class), UuidPost::class))
                ->analyze()->properties,
        )->keyBy('name');

        expect($props['key']['type'])->toBe('string');
    });
});

describe('variable-to-model bindings', function () {
    test('whenLoaded closure param binds to the relation target', function () {
        $props = collect((new ResourceAstAnalyzer(
            new ReflectionClass(ClosureParamShadowResource::class), Team::class,
        ))->analyze()->properties)->keyBy('name');

        expect($props['loaded_owner']['type'])->toBe('User')
            ->and($props['mapped_members']['type'])->toBe('User[]')
            ->and($props['outer_member']['type'])->toBe('string');
    });

    // 'members' is a to-many relation: the closure param holds the whole collection, not one
    // element, so a bare return resolves to the collection type `User[]` — never the singular
    // element model `User`.
    test('whenLoaded closure param binds to the collection type for a to-many relation', function () {
        $props = collect((new ResourceAstAnalyzer(
            new ReflectionClass(ClosureParamShadowResource::class), Team::class,
        ))->analyze()->properties)->keyBy('name');

        expect($props['loaded_members_bare']['type'])->toBe('User[]');
        expect($props['loaded_members_bare']['type'])->not->toBe('User');
    });

    test('relation chain first() yields the element or null', function () {
        $props = collect((new ResourceAstAnalyzer(
            new ReflectionClass(RelationChainResource::class), Team::class,
        ))->analyze()->properties)->keyBy('name');

        expect($props['first_member']['type'])->toBe('User | null');
    });

    test('foreach over a many-relation binds the loop variable', function () {
        $props = collect((new ResourceAstAnalyzer(
            new ReflectionClass(LoopReturnResource::class), Order::class,
        ))->analyze()->properties)->keyBy('name');

        expect($props['first_item_name']['type'])->toBe('string');
    });
});

describe('local variable bindings — review follow-up regressions', function () {
    // $localVarBindings from toArray() must not leak into a method reached via a `...$this->method()` spread.
    test('a spread method\'s own local var bindings do not leak from or into toArray()', function () {
        $props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(LocalVarSpreadResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');

        expect($props['x']['type'])->toBe('number')
            ->and($props['y']['type'])->toBe('string');
    });

    // Each return reads the top-level assignment live where it stands, never the last one in the body.
    test('two top-level assignments to the same var across return branches each type the return they precede', function () {
        $props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(LocalVarGuardClauseResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');

        $order = new Order;
        $order->forceFill(['id' => 3, 'notes' => 'Ring twice']);

        expect($props['early']['type'])->toBe('string')
            ->and($props['late']['type'])->toBe('number')
            ->and(new LocalVarGuardClauseResource($order)->resolve(Request::create('/', 'GET', ['early' => 1])))->toBe(['early' => 'Ring twice'])
            ->and(new LocalVarGuardClauseResource($order)->resolve(Request::create('/')))->toBe(['late' => 3]);
    });

    // A foreach binding, compound assignment, increment and by-ref alias are writes too, not just Assign.
    test('non-Assign reassignment forms are recognized and degrade to unknown', function () {
        $props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(LocalVarReassignResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');

        expect($props['via_foreach']['type'])->toBe('unknown')
            ->and($props['via_concat']['type'])->toBe('unknown')
            ->and($props['via_increment']['type'])->toBe('unknown')
            ->and($props['via_ref']['type'])->toBe('unknown');
    });

    // A regression here hangs CI rather than failing an assertion, so the wall-clock bound is the real check.
    test('mutual and self-referential local var bindings terminate instead of hanging', function () {
        $start = microtime(true);

        $props = collect(
            (new ResourceAstAnalyzer(new ReflectionClass(LocalVarRecursionResource::class), Order::class))
                ->analyze()->properties,
        )->keyBy('name');

        expect(microtime(true) - $start)->toBeLessThan(5.0)
            ->and($props['mutual']['type'])->toBe('unknown')
            ->and($props['self']['type'])->toBe('unknown');
    });
});

// Every emitted type token must arrive with a matching import; these four paths each used to drop one.

test('the customImports map survives every result collector', function () {
    // analyzeReturnArray() already merged the map; the inline-array, merge() and variable-assignment
    // collectors dropped it, so their tokens reached the file with no import at all.
    $analysis = new ResourceAstAnalyzer(
        new ReflectionClass(CustomImportChannelResource::class), Order::class,
    )->analyze();
    $props = collect($analysis->properties)->keyBy('name');

    expect($props['inline_meta']['type'])->toBe('{ cfg: MenuSettingsType }')
        ->and($props['merged_meta']['type'])->toBe('PageMetaType')
        ->and($props['assigned_meta']['type'])->toBe('WidgetConfigType')
        ->and($analysis->customImports)->toHaveKeys([
            '@js/types/settings',
            '@js/types/page-meta',
            '@js/types/widget-config',
        ]);
});

test('a $hidden filter key still gets a Pick<> reference by default, since hidden columns are published', function () {
    config()->set('ts-publish.models.exclude_hidden', false);

    $props = collect(
        new ResourceAstAnalyzer(new ReflectionClass(PostAttachmentFilterResource::class), Post::class)
            ->analyze()->properties,
    )->keyBy('name');

    expect($props['attachment_public']['type'])->toBe("Pick<Attachment, 'id' | 'filename'>")
        ->and($props['attachment_hidden']['type'])->toBe("Pick<Attachment, 'id' | 'internal_notes'>");
});

test('a $hidden filter key falls back to inline expansion instead of Pick<> when exclude_hidden is enabled', function () {
    // Pick<T, K> constrains K to keyof T, and exclude_hidden keeps a $hidden column out of the model interface.
    config()->set('ts-publish.models.exclude_hidden', true);

    $props = collect(
        new ResourceAstAnalyzer(new ReflectionClass(PostAttachmentFilterResource::class), Post::class)
            ->analyze()->properties,
    )->keyBy('name');

    expect($props['attachment_public']['type'])->toBe("Pick<Attachment, 'id' | 'filename'>")
        ->and($props['attachment_hidden']['type'])->toBe('{ id: number; internal_notes: string | null }');
});

test('drops hidden columns from an implicitly-derived resource property set', function () {
    // except() derives its property set from every model attribute minus the named keys, so
    // it is implicit — a $hidden column must not survive even though it was never named.
    config()->set('ts-publish.models.exclude_hidden', true);

    $props = collect(
        new ResourceAstAnalyzer(new ReflectionClass(UserExceptResource::class), User::class)
            ->analyze()->properties,
    )->keyBy('name');

    expect($props)->not->toHaveKey('password')
        ->and($props)->not->toHaveKey('remember_token')
        ->and($props)->toHaveKey('name');
});

test('keeps a hidden column the resource named explicitly', function () {
    // only() takes the property set verbatim from the named keys, so it is explicit — a
    // $hidden column the caller named must still come through.
    config()->set('ts-publish.models.exclude_hidden', true);

    $props = collect(
        new ResourceAstAnalyzer(new ReflectionClass(UserOnlyHiddenResource::class), User::class)
            ->analyze()->properties,
    )->keyBy('name');

    expect($props)->toHaveKey('password')
        ->and($props['password']['type'])->toBe('string');
});

test('a relation except() drops hidden columns from the derived key list', function () {
    // WarehouseResource::last_user_activity_by_mostly = $this->last_user_activity_by?->except(['id', 'name'])
    // is a multi-model accessor union (CrmUser|User); each arm now references its own model via
    // Pick<>, whose key set comes from publishedColumnNames() — so $hidden columns drop there too.
    config()->set('ts-publish.models.exclude_hidden', true);

    $props = collect(
        new ResourceAstAnalyzer(new ReflectionClass(WarehouseResource::class), Warehouse::class)
            ->analyze()->properties,
    )->keyBy('name');

    $type = $props['last_user_activity_by_mostly']['type'];

    expect($type)->not->toContain('password')
        ->and($type)->not->toContain('remember_token')
        ->and($type)->toContain("'email'");
});

test('a multi-model accessor union references each same-basename arm as its own Pick<>', function () {
    // Warehouse::lastUserActivityBy is Attribute<CrmUser|User|null, never>. At the analyzer level, before
    // alias rewriting, both arms render class_basename() as the bare 'User' — they must still stay two
    // distinct arms, keyed by FQCN, rather than the second being deduped away by its rendered string.
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(WarehouseResource::class), Warehouse::class)
        ->analyze();

    $type = collect($analysis->properties)->keyBy('name')['last_user_activity_by_mostly']['type'];

    expect(substr_count($type, 'Pick<User, '))->toBe(2)
        ->and($analysis->inlineModelFqcns['last_user_activity_by_mostly'])->toBe([CrmUser::class, User::class]);
});

test('a multi-model accessor union of two unrelated models keeps both per-arm FQCNs', function () {
    // Warehouse::lastCheckedBy is Attribute<Image|User|null, never> — Image and User share no basename,
    // so this pins the FQCN list still carries both models even without a basename collision to expose it.
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(WarehouseResource::class), Warehouse::class)
        ->analyze();

    $type = collect($analysis->properties)->keyBy('name')['last_checked_by_mostly']['type'];

    expect($type)->toContain('Pick<Image, ')
        ->and($type)->toContain('Pick<User, ')
        ->and($analysis->inlineModelFqcns['last_checked_by_mostly'])->toBe([Image::class, User::class]);
});

test('a declining arm never registers its own FQCN against an occurrence it did not produce', function () {
    // probe_mixed filters on 'phone', a column on App\Models\User but not Crm\Models\User: the CrmUser
    // arm declines Pick<> and falls back to { id: number } — no bare 'User' token — while the other arm
    // resolves to Pick<User, ...>. Only one FQCN belongs in the queue: one per real occurrence, not per arm.
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(WarehouseResource::class), Warehouse::class)
        ->analyze();

    $type = collect($analysis->properties)->keyBy('name')['probe_mixed']['type'];

    expect($type)->toBe("{ id: number } | Pick<User, 'id' | 'phone'> | null")
        ->and($analysis->inlineModelFqcns['probe_mixed'])->toBe([User::class]);
});

test('relation except() expands to database columns only, matching Model::except() at runtime', function () {
    // HasAttributes::except() iterates getAttributes(): it never reads $this->relations, and
    // mergeAttributeFromAttributeCasts() refuses to merge a get-only Attribute back into $attributes.
    $analyzer = new class(new ReflectionClass(WarehouseResource::class), Warehouse::class) extends ResourceAstAnalyzer
    {
        /** @return array{type: string, enumFqcns: list<class-string>, modelFqcns: list<class-string>, customImports: array<string, list<string>>} */
        public function expose(): array
        {
            return $this->resolveFilteredRelationType(Image::class, ['created_at', 'updated_at'], false);
        }
    };

    // Every column create_images_table declares, in migration order, minus the two excluded keys.
    $expected = '{ id: number; imageable_type: string; imageable_id: number; url: string; '
        .'alt_text: string | null; disk: string; path: string; mime_type: string; size_bytes: number; '
        .'width: number | null; height: number | null; sort_order: number; metadata: unknown[] | null }';

    expect($analyzer->expose()['type'])->toBe($expected);
});

test('relation except() honours models.exclude_hidden on the columns it keeps', function (bool $excludeHidden, bool $passwordPresent) {
    config()->set('ts-publish.models.exclude_hidden', $excludeHidden);

    $analyzer = new class(new ReflectionClass(WarehouseResource::class), Warehouse::class) extends ResourceAstAnalyzer
    {
        /** @return array{type: string} */
        public function expose(): array
        {
            return $this->resolveFilteredRelationType(User::class, ['created_at', 'updated_at'], false);
        }
    };

    $type = $analyzer->expose()['type'];

    expect(str_contains($type, 'password:'))->toBe($passwordPresent)
        ->and(str_contains($type, 'remember_token:'))->toBe($passwordPresent)
        ->and($type)->toContain('email: string');
})->with([
    'hidden excluded' => [true, false],
    'hidden kept' => [false, true],
]);

test('relation only() still resolves a named accessor and a named relation, unlike except()', function () {
    // HasAttributes::only() calls getAttribute() per named key, so both do come back at runtime. The
    // columns-only change touched the $include === false branch only, so this cannot fail from it: it is a
    // standing guard that the include branch keeps resolving accessors and relations, not proof of that fix.
    $analyzer = new class(new ReflectionClass(WarehouseResource::class), Warehouse::class) extends ResourceAstAnalyzer
    {
        /** @return array{type: string, enumFqcns: list<class-string>, modelFqcns: list<class-string>, customImports: array<string, list<string>>} */
        public function expose(): array
        {
            return $this->resolveFilteredRelationType(User::class, ['name', 'initials', 'posts'], true);
        }
    };

    expect($analyzer->expose()['type'])->toBe('{ name: string; initials: string; posts: Post[] }');
});

test('an inline array member keeps its own per-occurrence FQCNs from a multi-FQCN accessor', function () {
    // probe_nested = ['first' => $this->last_user_activity_by, 'second' => $this->manager]. first is a
    // multi-FQCN accessor (CrmUser|User), so its two classFqcns plus second's single one must all
    // survive in occurrence order — not collapse through the array literal's self-keyed model map.
    $analysis = new ResourceAstAnalyzer(
        new ReflectionClass(WarehouseResource::class), Warehouse::class,
    )->analyze();

    expect($analysis->inlineModelFqcns)->toHaveKey('probe_nested')
        ->and($analysis->inlineModelFqcns['probe_nested'])->toBe([CrmUser::class, User::class, User::class]);
});

test('analyzeCoalesce() keeps the surviving operands FQCN channels', function () {
    $analysis = new ResourceAstAnalyzer(
        new ReflectionClass(CoalesceChannelResource::class), Order::class,
    )->analyze();
    $props = collect($analysis->properties)->keyBy('name');

    expect($props['buyer']['type'])->toBe('User | null')
        ->and($analysis->modelFqcns)->toContain(User::class)
        ->and($props['status']['type'])->toBe('OrderStatusType')
        ->and($analysis->directEnumFqcns)->toContain(OrderStatus::class);
});

test('a reflected $this->method() return dispatches its enum and model FQCNs', function () {
    // The raw [...$tsInfo] spread carried enumFqcns/classFqcns, which no dispatcher reads.
    $analysis = new ResourceAstAnalyzer(
        new ReflectionClass(ReflectedMethodChannelResource::class), Order::class,
    )->analyze();
    $props = collect($analysis->properties)->keyBy('name');

    expect($props['fallback_status']['type'])->toBe('StatusType')
        ->and($analysis->directEnumFqcns)->toContain(Status::class)
        ->and($props['fallback_owner']['type'])->toBe('User')
        ->and($analysis->modelFqcns)->toContain(User::class);
});

test('SomeClass::CONSTANT resolves the constant value without regressing Foo::class or enum cases', function () {
    $analysis = new ResourceAstAnalyzer(
        new ReflectionClass(ClassConstantResource::class), Order::class,
    )->analyze();
    $props = collect($analysis->properties)->keyBy('name');

    $nestedChannelsShape = '{ in_app: { status_updates: boolean; comments: boolean }; '
        .'digest: { status_updates: boolean; comments: boolean } }';

    expect($props['owner_minimum_channels']['type'])->toBe($nestedChannelsShape)
        ->and($props['max_retries']['type'])->toBe('number')
        ->and($props['schema_version']['type'])->toBe('number')
        // parent::CONSTANT, resolved from AbstractVersionedResource via getParentClass().
        ->and($props['base_version']['type'])->toBe('number')
        // A constant whose own initializer is another class's enum case.
        ->and($props['default_status']['type'])->toBe('StatusType')
        ->and($analysis->directEnumFqcns)->toContain(Status::class)
        // The left arm ($this->totally_unmapped_field) is unresolvable, so the nested array constant on the right wins.
        ->and($props['fallback_channels']['type'])->toBe($nestedChannelsShape)
        // A plain list where every element agrees resolves to an element array.
        ->and($props['channel_tags']['type'])->toBe('string[]')
        // A list whose elements don't agree resolves to a union element array.
        ->and($props['mixed_tags']['type'])->toBe('(string | number)[]')
        // A list nested inside a keyed constant resolves the same way a top-level one does.
        ->and($props['nested_tags']['type'])->toBe('{ primary: string[]; secondary: string[] }')
        // Negative case: an undefined-constant reference degrades to unknown at read time
        // instead of throwing and aborting the whole generation run.
        ->and($props['broken_channels']['type'])->toBe('unknown')
        // A flat list one past MAX_CONSTANT_ARRAY_ELEMENTS: the cap counts only arrays that inline a shape per element.
        ->and($props['over_element_limit']['type'])->toBe('number[]')
        // Negative case: one level past MAX_CONSTANT_ARRAY_DEPTH.
        ->and($props['over_depth_limit']['type'])->toBe('unknown')
        // An enum case nested inside a keyed constant — the FQCN must survive embedding.
        ->and($props['status_map']['type'])->toBe('{ status: OrderStatusType }')
        ->and($analysis->directEnumFqcns)->toContain(OrderStatus::class)
        // An enum case nested inside a list constant — same requirement, list shape.
        ->and($props['status_list']['type'])->toBe('OrderStatusType[]')
        // All-int, non-sequential keys, kept as JSON writes them; the resource's publisher re-indexes them into a list.
        ->and($props['all_int_keys']['type'])->toBe('{ "200": string; "404": string }')
        // A mixed string/int-keyed constant keeps its keys, the int one written as JSON writes it.
        ->and($props['mixed_keys']['type'])->toBe('{ a: number; "5": string }')
        // New behaviour: `Foo::class` now types as a plain string instead of unknown. The four
        // risky call sites never reach this branch — they resolve their ClassConstFetch argument
        // directly, without going through analyzeValueExpression() — so this is new behaviour, not a guard.
        ->and($props['resource_marker']['type'])->toBe('string')
        // Unaffected: an enum case reached through EnumResource::make() — a separate,
        // pre-existing path (EnumWrapPayload::fromArgument()) this feature does not touch.
        ->and($props['status_marker']['type'])->toBe('AsEnum<typeof Status>')
        ->and($analysis->wrapConstFqcns('status_marker'))->toBe([Status::class]);
});

describe('toResource() and toResourceCollection() after a `?->` that can end the chain', function () {
    test('add null where a `?->` earlier in the same chain can end it, and only there', function () {
        $props = collect(resolve(AstEngine::class)->analyze(ShortCircuitedCategoryResource::class)->properties)
            ->mapWithKeys(fn (array $p): array => [$p['name'] => $p['type']]);

        expect($props->all())->toBe([
            'grandparent' => 'CategoryResource | null',
            'grandparent_proxy' => 'CategoryResource | null',
            'grandparent_explicit' => 'CategoryResource | null',
            'local_grandparent' => 'CategoryResource',
            'siblings_static' => 'CategoryResource[]',
        ]);
    });

    test('a sibling list read through a nullable parent publishes null, with or without its own `?->`', function () {
        $props = collect(resolve(AstEngine::class)->analyze(CategoryLineageResource::class)->properties)
            ->mapWithKeys(fn (array $p): array => [$p['name'] => $p['type']]);

        expect($props['parent_siblings'])->toBe('CategoryResource[] | null')
            ->and($props['parent_siblings_nullsafe'])->toBe('CategoryResource[] | null')
            ->and($props['parent_nullsafe_resource'])->toBe('CategoryResource | null');
    });
});

describe('ResourceAstAnalyzer with MerchantResource (toResource()/toResourceCollection())', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(MerchantResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Merchant::class))->analyze();
        $this->props = collect($this->analysis->properties)->keyBy('name');
        $this->nested = $this->analysis->nestedResources;
    });

    test('whenLoaded closure toResource() resolves the related model by naming convention', function () {
        expect($this->props['owner_via_closure']['type'])->toBe('UserResource | null')
            ->and($this->props['owner_via_closure']['optional'])->toBeTrue()
            ->and($this->nested)->toHaveKey('owner_via_closure', UserResource::class);
    });

    test('whenLoaded closure toResource(SomeResource::class) honours the explicit argument', function () {
        expect($this->props['owner_explicit']['type'])->toBe('UserResource | null')
            ->and($this->props['owner_explicit']['optional'])->toBeTrue()
            ->and($this->nested)->toHaveKey('owner_explicit', UserResource::class);
    });

    test('toResource(SomeResource::SOME_CONSTANT) — a non-::class constant — degrades to unknown, not a wrong resource', function () {
        expect($this->props['owner_variant_constant']['type'])->toBe('unknown')
            ->and($this->nested)->not->toHaveKey('owner_variant_constant');
    });

    test('$this->relation->toResource() resolves directly, without a whenLoaded wrapper', function () {
        expect($this->props['owner_direct']['type'])->toBe('UserResource')
            ->and($this->props['owner_direct']['optional'])->toBeFalse()
            ->and($this->nested)->toHaveKey('owner_direct', UserResource::class);
    });

    test('whenLoaded closure toResourceCollection() resolves the element model by convention', function () {
        // UserCollection declares a toArray() of its own, whose keys Laravel sends for the guessed collection; over no
        // rows the guess builds a plain ResourceCollection instead, nested as `[]`.
        expect($this->props['staff_via_closure']['type'])->toBe('UserCollection | never[]')
            ->and($this->props['staff_via_closure']['optional'])->toBeTrue()
            ->and($this->nested)->toHaveKey('staff_via_closure', UserCollection::class);
    });

    test('whenLoaded closure toResourceCollection(SomeResource::class) honours the explicit argument', function () {
        expect($this->props['staff_explicit']['type'])->toBe('UserResource[]')
            ->and($this->props['staff_explicit']['optional'])->toBeTrue()
            ->and($this->nested)->toHaveKey('staff_explicit', UserResource::class);
    });

    test('toResource() prefers the #[UseResource] attribute over the naming convention', function () {
        // Non-vacuous: Workbench\App\Http\Resources\TrackingEventResource is the naming-convention
        // candidate for the related model and genuinely exists — an inverted order would resolve
        // to it instead of EventLogResource, so this assertion can actually discriminate.
        expect(class_exists(AppTrackingEventResource::class))->toBeTrue();

        expect($this->props['history_event']['type'])->toBe('EventLogResource | null')
            ->and($this->props['history_event']['optional'])->toBeTrue()
            ->and($this->nested)->toHaveKey('history_event', EventLogResource::class);
    })->skip(
        ! class_exists('Illuminate\Database\Eloquent\Attributes\UseResource'),
        'UseResource attribute requires Laravel 12.29+',
    );

    test('toResource() degrades to unknown when the related model has no matching resource class', function () {
        // Guards the fixture itself: if either candidate ever gets created, this test would need
        // a different negative case rather than silently passing for the wrong reason.
        expect(class_exists('Workbench\App\Http\Resources\ActivityResource'))->toBeFalse()
            ->and(class_exists('Workbench\App\Http\Resources\Activity'))->toBeFalse();

        expect($this->props['filing']['type'])->toBe('unknown')
            ->and($this->nested)->not->toHaveKey('filing');
    });

    test('toResource() degrades to unknown when the related model is not under a \Models\ namespace', function () {
        // Guards the fixture itself: DatabaseNotification must stay outside \Models\ for this to
        // exercise guessResourceName()'s bail-to-[] branch rather than the no-candidate-exists one.
        expect(str_contains(DatabaseNotification::class, '\Models\\'))->toBeFalse();

        expect($this->props['alert']['type'])->toBe('unknown')
            ->and($this->nested)->not->toHaveKey('alert');
    });

    test('toResource() prefers the Resource-suffixed naming candidate over the bare one', function () {
        // Non-vacuous: Workbench\App\Http\Resources\Registrar (bare) also exists — an inverted
        // candidate order would resolve to it instead of RegistrarResource.
        expect(class_exists(BareRegistrarResource::class))->toBeTrue();

        expect($this->props['registrar']['type'])->toBe('RegistrarResource | null')
            ->and($this->props['registrar']['optional'])->toBeTrue()
            ->and($this->nested)->toHaveKey('registrar', RegistrarResource::class);
    });

    test('toResourceCollection() prefers the guessed {X}Collection class over the bare resource', function () {
        // Non-vacuous: SupplierResource (the bare fallback) also exists and collects a DIFFERENT
        // element than SupplierCollection does, so the two possible orderings are distinguishable.
        expect(class_exists(SupplierResource::class))->toBeTrue();

        expect($this->props['suppliers']['type'])->toBe('SupplierCollection | never[]')
            ->and($this->props['suppliers']['optional'])->toBeTrue()
            ->and($this->nested)->toHaveKey('suppliers', SupplierCollection::class);
    });

    test('toResourceCollection() publishes the body of the #[UseResourceCollection] class naming no resource, without falling through', function () {
        // RegistrarResource exists and would be the WRONG fallback element type if the matched
        // #[UseResourceCollection] attribute fell through instead of stopping hard.
        expect(class_exists(RegistrarResource::class))->toBeTrue();

        expect($this->props['registrars']['type'])->toBe('RegistrarGroupCollection | never[]')
            ->and($this->nested)->toHaveKey('registrars', RegistrarGroupCollection::class);
    })->skip(
        ! class_exists('Illuminate\Database\Eloquent\Attributes\UseResourceCollection'),
        'UseResourceCollection attribute requires Laravel 12.29+',
    );

    test('whenLoaded closure ->map->only() resolves the HigherOrderCollectionProxy per element', function () {
        // A `|` nested inside the braces leaves the list unparenthesized.
        expect($this->props['staff_map_only']['type'])
            ->toBe('{ id: number; name: string; role: RoleType | null; last_login_at: string | null }[]')
            ->and($this->props['staff_map_only']['optional'])->toBeTrue()
            ->and($this->analysis->inlineEnumFqcns)->toHaveKey('staff_map_only')
            ->and($this->analysis->inlineEnumFqcns['staff_map_only'])->toContain(Role::class);
    });

    test('whenLoaded closure ->map->except() resolves the complement per element', function () {
        expect($this->props['registrars_map_except']['type'])->toBe('{ name: string }[]')
            ->and($this->props['registrars_map_except']['optional'])->toBeTrue();
    });

    test('->map->only() on a singular relation param stays unknown, not the element shape', function () {
        // historyEvent is a BelongsTo: $m binds to varModelBindings, not varCollectionBindings,
        // so the ->map proxy must not match — a guess here would silently mistype a real property.
        expect($this->props['history_event_map_only']['type'])->toBe('unknown');
    });

    test('an empty registry fails open, so a convention guess outside the published set still resolves', function () {
        // RunnerForSource never calls collect(), so single-file watch-mode regeneration analyzes
        // with an empty registry. Failing closed there would strip every nested resource.
        expect(PublishedResourceRegistry::isEmpty())->toBeTrue();

        expect($this->props['unpublished_guess']['type'])->toBe('AttachmentResource | null')
            ->and($this->nested)->toHaveKey('unpublished_guess', AttachmentResource::class)
            ->and($this->props['unpublished_guess_collection']['type'])->toBe('AttachmentCollection | never[]')
            ->and($this->nested)->toHaveKey('unpublished_guess_collection', AttachmentCollection::class);
    });

    test('a convention-guessed resource outside the published set is not resolved', function () {
        // Non-vacuous: every losing candidate genuinely exists — only #[TsExclude] keeps the two
        // Attachment classes out of the published set, so class_exists() alone would accept them.
        expect(class_exists(AttachmentResource::class))->toBeTrue()
            ->and(class_exists(AttachmentCollection::class))->toBeTrue()
            ->and(class_exists(UserResource::class))->toBeTrue();

        PublishedResourceRegistry::register([TeamResource::class]);

        $reflection = new ReflectionClass(MerchantResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, Merchant::class))->analyze();
        $props = collect($analysis->properties)->keyBy('name');

        expect($props['unpublished_guess']['type'])->toBe('unknown')
            ->and($props['unpublished_guess_collection']['type'])->toBe('unknown')
            ->and($analysis->nestedResources)->not->toHaveKey('unpublished_guess')
            ->and($analysis->nestedResources)->not->toHaveKey('unpublished_guess_collection')
            // Every convention branch is gated, not just the Attachment fixture's.
            ->and($props['owner_via_closure']['type'])->toBe('unknown')
            // An explicitly named resource is the developer's declaration and stays ungated.
            ->and($props['owner_explicit']['type'])->toBe('UserResource | null')
            ->and($analysis->nestedResources)->toHaveKey('owner_explicit', UserResource::class);

        PublishedResourceRegistry::reset();
    });
});

describe('collectedResourceClass() naming-convention branch is gated on the published set', function () {
    test('an empty registry fails open, so a convention guess outside the published set still resolves', function () {
        expect(PublishedResourceRegistry::isEmpty())->toBeTrue();

        $reflection = new ReflectionClass(LedgerCollection::class);
        $analysis = (new ResourceAstAnalyzer($reflection))->analyze();
        $data = collect($analysis->properties)->firstWhere('name', 'data');

        // Laravel's collects() takes the bare Ledger before LedgerResource whenever the bare class exists.
        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('Ledger[]')
            ->and($analysis->nestedResources)->toHaveKey('data', Ledger::class);
    });

    test('the naming convention resolves its Resource-suffixed candidate when published', function () {
        PublishedResourceRegistry::register([SupplierSummaryResource::class]);

        $reflection = new ReflectionClass(SupplierSummaryCollection::class);
        $analysis = (new ResourceAstAnalyzer($reflection))->analyze();
        $data = collect($analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('SupplierSummaryResource[]')
            ->and($analysis->nestedResources)->toHaveKey('data', SupplierSummaryResource::class);

        PublishedResourceRegistry::reset();
    });

    test('the naming convention resolves its bare, unsuffixed candidate when published', function () {
        // Non-vacuous: Admin\StoreResource does not exist, so only the bare candidate can resolve.
        expect(class_exists('Workbench\App\Http\Resources\Admin\StoreResource'))->toBeFalse();

        PublishedResourceRegistry::register([AdminStore::class]);

        $reflection = new ReflectionClass(AdminStoreCollection::class);
        $analysis = (new ResourceAstAnalyzer($reflection))->analyze();
        $data = collect($analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('Store[]')
            ->and($analysis->nestedResources)->toHaveKey('data', AdminStore::class);

        PublishedResourceRegistry::reset();
    });

    test('the bare candidate decides, so neither is collected while it is unpublished', function () {
        // Non-vacuous: both candidates genuinely exist — only #[TsExclude] keeps them
        // out of the published set, so class_exists() alone would accept either.
        expect(class_exists(LedgerResource::class))->toBeTrue()
            ->and(class_exists(Ledger::class))->toBeTrue();

        PublishedResourceRegistry::register([UserResource::class]);

        $reflection = new ReflectionClass(LedgerCollection::class);
        $analysis = (new ResourceAstAnalyzer($reflection))->analyze();
        $data = collect($analysis->properties)->firstWhere('name', 'data');

        expect($data)->not->toBeNull()
            ->and($data['type'])->toBe('unknown[]')
            ->and($analysis->nestedResources)->not->toHaveKey('data');

        PublishedResourceRegistry::reset();
    });
});

describe('ResourceAstAnalyzer with NestedResourceSpreadResource (spread-of-a-resource inside a nested array)', function () {
    beforeEach(function () {
        $this->analysis = (new ResourceAstAnalyzer(new ReflectionClass(NestedResourceSpreadResource::class), Team::class))
            ->analyze();
        $this->props = collect($this->analysis->properties)->keyBy('name');
    });

    test('spread of a resolved resource plus a sibling key intersects, minus the overridden key, inside a mapped multi-statement closure', function () {
        // 'profile' is a real UserResource key too (Profile | null) — PHP's spread lets the
        // explicit 'profile' win, so the resource arm must Omit<> it, not intersect it.
        expect($this->props['members_with_profile']['type'])
            ->toBe("(Omit<UserResource, 'profile'> & { profile: ProfileResource })[]")
            ->and($this->props['members_with_profile']['optional'])->toBeTrue()
            ->and(array_values($this->analysis->nestedResources))->toContain(UserResource::class)
            ->and(array_values($this->analysis->nestedResources))->toContain(ProfileResource::class);
    });

    test('spread alone with no sibling keys collapses to just the resource type', function () {
        expect($this->props['members_bare']['type'])->toBe('UserResource[]')
            ->and($this->props['members_bare']['optional'])->toBeTrue();
    });

    test('a spread of a bound model\'s toArray() intersects the model with the literal\'s own keys', function () {
        // 'flag' is not a User column, but the arm is Omit<>'d anyway — the same unconditional
        // subtraction members_double_spread pins for 'note' against UserResource.
        expect($this->props['members_model_spread']['type'])->toBe("(Omit<User, 'flag'> & { flag: boolean })[]")
            ->and($this->props['members_model_spread']['optional'])->toBeTrue()
            ->and(array_values($this->analysis->modelFqcns))->toContain(User::class);
    });

    test('a to-many whenLoaded param\'s own toArray() spread is a Record<number, Model>, not the element model', function () {
        // $members is bound in varCollectionBindings (a list), not varModelBindings (one model), so
        // spreadModelToArrayFqcn() names no model for it. The spread renumbers the members 0..n, so
        // they key by index beside the literal's 'flag'.
        expect($this->props['members_collection_spread']['type'])->toBe('Record<number, User> & { flag: boolean }')
            ->and($this->props['members_collection_spread']['optional'])->toBeTrue()
            ->and($this->props['members_collection_spread']['type'])->not->toContain('Omit<')
            ->and($this->analysis->inlineModelFqcns['members_collection_spread'] ?? [])->toBe([User::class]);
    });

    test('a numeric-string key beside a collection spread keeps the intersection the body spells', function () {
        // '0' is the key 0, which overwrites the first member; ResourceTransformerTest pins the list it sends.
        expect($this->props['members_zero_key_spread']['type'])->toBe('Record<number, User> & { "0": boolean }')
            ->and($this->analysis->inlineModelFqcns['members_zero_key_spread'] ?? [])->toBe([User::class]);
    });

    test('two resource spreads plus a sibling key intersect in order, each Omit<>\'d against what later overrides it', function () {
        // 'note' is explicit and wins over both arms; ProfileResource (spread 2nd) wins its own
        // keys over UserResource (spread 1st) — so UserResource's arm excludes both.
        expect($this->props['members_double_spread']['type'])
            ->toBe("(Omit<UserResource, 'note' | keyof ProfileResource> & Omit<ProfileResource, 'note'> & { note: string })[]")
            ->and($this->props['members_double_spread']['optional'])->toBeTrue();
    });

    test('an untyped map() closure param falls back to the receiver\'s own relation binding', function () {
        expect($this->props['members_with_profile_untyped']['type'])
            ->toBe("(Omit<UserResource, 'profile'> & { profile: ProfileResource })[]")
            ->and($this->props['members_with_profile_untyped']['optional'])->toBeTrue();
    });

    test('an untyped map() closure param on a receiver bound to a singular relation stays unknown', function () {
        expect($this->props['owner_map_untyped']['type'])->toBe('unknown');
    });

    test('two spread arms colliding on real (non-id) keys: the earlier arm Omits the later arm\'s keyof, by construction', function () {
        // No explicit keys here — isolates the between-arms subtraction from the explicit-key one.
        expect($this->props['members_colliding_spread']['type'])
            ->toBe('(Omit<UserResource, keyof TeamMemberResource> & TeamMemberResource)[]')
            ->and($this->props['members_colliding_spread']['optional'])->toBeTrue();
    });

    test('a model arm, a resource arm, then a model arm again stays in source order across kinds', function () {
        // Mirror pair with members_resource_then_model_spread below. Both fail if arm collection
        // is ever grouped by kind instead of source order — a single-kind fixture can't show that.
        expect($this->props['members_model_then_resource_spread']['type'])->toBe(
            "(Omit<User, 'flag' | keyof UserResource | keyof User> & ".
            "Omit<UserResource, 'flag' | keyof User> & ".
            "Omit<User, 'flag'> & { flag: boolean })[]"
        )->and($this->props['members_model_then_resource_spread']['optional'])->toBeTrue();
    });

    test('the mirror order — resource, model, resource — also stays in source order across kinds', function () {
        expect($this->props['members_resource_then_model_spread']['type'])->toBe(
            "(Omit<UserResource, 'flag' | keyof User | keyof UserResource> & ".
            "Omit<User, 'flag' | keyof UserResource> & ".
            "Omit<UserResource, 'flag'> & { flag: boolean })[]"
        )->and($this->props['members_resource_then_model_spread']['optional'])->toBeTrue();
    });

    // Task 32 review, IMPORTANT-2: classifySpreadArm()'s new relation-chain predicate (added for the
    // top-level flatten path) also fires here — nested, so it must still intersect, not flatten.
    test('a $this->relation->toArray() spread nested in an inline array still intersects, never flattens', function () {
        expect($this->props['owner_relation_spread']['type'])
            ->toBe("Omit<User, 'flag'> & { flag: boolean }")
            ->and($this->props['owner_relation_spread']['type'])->not->toContain('email:')
            ->and(array_values($this->analysis->modelFqcns))->toContain(User::class);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// The model arm flattens $appends too, honoring that model's own #[TsCasts] —
// ModelArmAppendsResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ModelArmAppendsResource — the model arm includes $appends', function () {
    it('flattens an $appends attribute alongside real columns, honoring the model\'s own #[TsCasts]', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(ModelArmAppendsResource::class), User::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props->has('line_1'))->toBeTrue()
            ->and($props->has('full_address'))->toBeTrue()
            ->and($props['full_address']['type'])->toBe('string | null')
            ->and($props['id']['type'])->toBe('number');
    });
});

describe('ResourceAstAnalyzer with BranchedInlineFqcnResource (branch union nullability)', function () {
    beforeEach(function () {
        $reflection = new ReflectionClass(BranchedInlineFqcnResource::class);
        $this->analysis = (new ResourceAstAnalyzer($reflection, Warehouse::class))->analyze();
    });

    // Both branches are `$this->regional_hub?->only([...])`, so each arm arrives already nullable.
    test('two nullable branch arms union under one trailing null instead of one null per arm', function () {
        $type = collect($this->analysis->properties)->firstWhere('name', 'regional_hub_contacts')['type'];

        expect($type)->toBe(
            '{ primaryContact: User | null; manager: User | null }'
            .' | { manager: User | null; secondaryContact: User | null; primaryContact: User | null } | null'
        )->and($type)->not->toContain('} | null | {');
    });
});

describe('ResourceAstAnalyzer with BranchedMorphUnionResource (branch union resources)', function () {
    // Image::reviewable() unions two resources that share a basename; each branch's `review` spells it once.
    test('mergeReturnBranches() keeps each branch\'s resources per occurrence, in order', function () {
        $reflection = new ReflectionClass(BranchedMorphUnionResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, Image::class))->analyze();

        expect($analysis->inlineResourceFqcns)->toBe([
            'review' => [CrmUserResource::class, UserResource::class, CrmUserResource::class, UserResource::class],
        ]);
    });

    test('every occurrence of the merged union is spelled by its own alias', function () {
        $transformer = new ResourceTransformer(BranchedMorphUnionResource::class);

        expect($transformer->properties['review']['type'])->toBe(
            '{ subject: CrmUserResource | WorkbenchUserResource }'
            .' | { subject: CrmUserResource | WorkbenchUserResource; label: string | null }'
        );
    });
});

describe('ResourceTransformer with a #[TsCasts] entry that brings its own import', function () {
    // Its text is the app's own, so no queue of the analyzed value may alias the bare names it spells.
    test('a class-level cast over a resource union publishes the cast as written, with its own import', function () {
        $transformer = new ResourceTransformer(CastMorphUnionResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('UserResource | null')
            ->and($transformer->typeImports['@js/types/user'])->toBe(['UserResource']);
    });

    test('a method-level cast over a resource union publishes the cast as written, with its own import', function () {
        $transformer = new ResourceTransformer(MethodCastMorphUnionResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('UserResource | null')
            ->and($transformer->typeImports['@js/types/user'])->toBe(['UserResource']);
    });

    test('a class-level cast over a key reading two same-named models publishes the cast as written', function () {
        $transformer = new ResourceTransformer(CastMorphModelResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('User | null')
            ->and($transformer->typeImports['@js/types/user'])->toBe(['User']);
    });

    test('a method-level cast over a key reading two same-named models publishes the cast as written', function () {
        $transformer = new ResourceTransformer(MethodCastMorphModelResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('User | null')
            ->and($transformer->typeImports['@js/types/user'])->toBe(['User']);
    });

    test('a model-level cast over a key reading two same-named models publishes the cast as written', function () {
        $transformer = new ResourceTransformer(ModelCastReadResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('User | null')
            ->and($transformer->typeImports['@js/types/user'])->toBe(['User']);
    });

    test('a class-level cast over a key reading two same-named enums publishes the cast as written', function () {
        $transformer = new ResourceTransformer(CastTwoEnumResource::class);

        expect($transformer->properties['review_priority']['type'])->toBe('StatusType | null')
            ->and($transformer->typeImports['@js/types/status'])->toBe(['StatusType']);
    });

    test('a method-level cast over a key reading two same-named enums publishes the cast, and adds no enum import', function () {
        $transformer = new ResourceTransformer(MethodCastTwoEnumResource::class);

        expect($transformer->properties['review_priority']['type'])->toBe('StatusType | null')
            ->and($transformer->typeImports['@js/types/status'])->toBe(['StatusType'])
            ->and(collect($transformer->typeImports)->flatten()->all())->not->toContain('PriorityType');
    });
});

describe('ResourceTransformer with a #[TsCasts] entry that brings no import', function () {
    // Its text spells the package's names, so the file keeps the imports it relies on and the alias pass still runs.
    test('a method-level cast keeps the enum import its text spells', function () {
        $transformer = new ResourceTransformer(MethodCastNoImportResource::class);

        expect($transformer->properties['role']['type'])->toBe('RoleType | null')
            ->and(collect($transformer->typeImports)->flatten()->all())->toBe(['RoleType']);
    });

    test('a class-level cast naming an enum the file aliases is aliased', function () {
        $transformer = new ResourceTransformer(CastAliasedEnumResource::class);

        expect($transformer->properties['status']['type'])->toBe('WorkbenchStatusType | null');
    });

    test('a method-level cast naming an enum the file aliases is aliased', function () {
        $transformer = new ResourceTransformer(MethodCastAliasedEnumResource::class);

        expect($transformer->properties['status']['type'])->toBe('WorkbenchStatusType | null');
    });

    // The cast spells one `User`, so only the first class the key read stays, and with no second `User` no alias.
    test('a resource cast without an import, over its model\'s cast with an import, names the key\'s own class', function () {
        $transformer = new ResourceTransformer(CastOverModelCastResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('User | null')
            ->and($transformer->typeImports)->toBe(['../../../../../../workbench/crm/models' => ['User']]);
    });

    test('a class-level cast without an import, over a method-level one with an import, is aliased', function () {
        $transformer = new ResourceTransformer(ClassCastOverMethodCastResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('CrmUserResource | null');
    });

    test('a method-level cast without an import, over a spread helper\'s one with an import, is aliased', function () {
        $transformer = new ResourceTransformer(HostCastOverHelperCastResource::class);

        expect($transformer->properties['reviewable']['type'])->toBe('CrmUserResource | null');
    });
});

describe('ResourceAstAnalyzer with BranchedCastSpreadResource (cast keys through a spread and a branch merge)', function () {
    // Each branch spreads a helper whose cast has an import: the key travels through merge() and then the branch merge.
    test('the key a spread helper\'s cast retypes with an import reaches the merged analysis and stays unaliased', function () {
        $reflection = new ReflectionClass(BranchedCastSpreadResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, Image::class))->analyze();

        expect($analysis->casts)->toBe(['reviewable' => ['type' => 'UserResource | null', 'import' => '@js/types/user']])
            ->and((new ResourceTransformer(BranchedCastSpreadResource::class))->properties['reviewable']['type'])
            ->toBe('UserResource | null');
    });
});

describe('AstEngine::analyze() with a method-level #[TsCasts] entry', function () {
    test('an entry with an import is published as written', function () {
        $result = resolve(AstEngine::class)->analyze(MethodCastMorphUnionResource::class, 'toArray', null, 'tests/fixtures');

        expect(collect($result->properties)->firstWhere('name', 'reviewable')['type'])->toBe('UserResource | null');
    });

    test('an entry without an import keeps the import its text spells', function () {
        $result = resolve(AstEngine::class)->analyze(MethodCastNoImportResource::class, 'toArray', null, 'tests/fixtures');

        expect(collect($result->properties)->firstWhere('name', 'role')['type'])->toBe('RoleType | null')
            ->and(collect($result->typeImports)->flatten()->all())->toBe(['RoleType']);
    });

    test('an entry without an import naming an enum the file aliases is aliased', function () {
        $result = resolve(AstEngine::class)->analyze(MethodCastAliasedEnumResource::class, 'toArray', null, 'tests/fixtures');

        expect(collect($result->properties)->firstWhere('name', 'status')['type'])->toBe('WorkbenchStatusType | null');
    });
});

describe('ResourceTransformer aliasing an inline array in the order its type spells the class tokens', function () {
    test('a spread resource arm leads the queue, ahead of the members that follow it', function () {
        $transformer = new ResourceTransformer(SpreadBeforeMemberResource::class);

        expect($transformer->properties['members']['type'])
            ->toBe("(Omit<CrmUserResource, 'peer'> & { peer: WorkbenchUserResource })[]");
    });

    test('a spread model arm leads the queue too, ahead of the members that follow it', function () {
        $transformer = new ResourceTransformer(SpreadModelBeforeMemberResource::class);

        expect($transformer->properties['manager']['type'])
            ->toBe("Omit<WorkbenchUser, 'peer'> & { peer: CrmUser | null } | null");
    });

    test('a key declared twice queues its resources once, so a later member keeps its own alias', function () {
        $transformer = new ResourceTransformer(RedeclaredKeyResource::class);

        expect($transformer->properties['review']['type'])
            ->toBe('{ subject: CrmUserResource | WorkbenchUserResource; again: WorkbenchUserResource }');
    });

    test('a key declared twice queues its models once, so a later member keeps its own alias', function () {
        $transformer = new ResourceTransformer(RedeclaredKeyModelResource::class);

        expect($transformer->properties['review']['type'])
            ->toBe('{ subject: CrmUser | WorkbenchUser | null; again: WorkbenchUser | null }');
    });
});

describe('ResourceAstAnalyzer with an arbitrary method name', function () {
    test('analyzes a non-toArray array-returning method by name', function () {
        $reflection = new ReflectionClass(TagResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, Tag::class, 'summaryPayload'))->analyze();

        $names = array_column($analysis->properties, 'name');
        $label = collect($analysis->properties)->firstWhere('name', 'label');

        expect($names)->toContain('id', 'label')
            ->and($label['type'])->toBe('string')
            ->and($label['optional'])->toBeFalse();
    });

    test('a missing generic method yields an empty analysis instead of a model dump', function () {
        $reflection = new ReflectionClass(TagResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, Tag::class, 'noSuchMethod'))->analyze();

        expect($analysis->properties)->toBeEmpty();
    });

    test('an explicit "toArray" method name still falls back to the model dump', function () {
        $reflection = new ReflectionClass(EmptyWithMixinResource::class);
        $analysis = (new ResourceAstAnalyzer($reflection, User::class, 'toArray'))->analyze();

        $names = array_column($analysis->properties, 'name');

        expect($analysis->properties)->not->toBeEmpty()
            ->and($names)->toContain('id', 'name', 'email');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// merge()/mergeWhen()/mergeUnless() read `value:` by name — NamedMergeResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with NamedMergeResource — merge helpers read value: by name', function () {
    it('reads merge(value: …) as required and mergeWhen/mergeUnless(value: …, condition: …) as optional', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(NamedMergeResource::class), Post::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props['title']['type'])->toBe('string')
            ->and($props['title']['optional'])->toBeFalse()
            ->and($props['published']['type'])->toBe('string | null')
            ->and($props['published']['optional'])->toBeTrue()
            ->and($props['content']['type'])->toBe('string')
            ->and($props['content']['optional'])->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// A top-level spread none of the three arm shapes classify contributes nothing —
// DeclinedTopLevelSpreadResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with DeclinedTopLevelSpreadResource — an unclassifiable top-level spread', function () {
    it('declines the spread and keeps only the explicit key', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(DeclinedTopLevelSpreadResource::class), Post::class);
        $names = array_column($analyzer->analyze()->properties, 'name');

        expect($names)->toBe(['id']);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// A top-level spread reached from a NESTED array (via a trait/own-method call) must not
// flatten — $topLevel has to thread through, not reset — NestedMethodModelSpreadResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with NestedMethodModelSpreadResource — $topLevel threads through a method spread', function () {
    it('does not flatten a model spread reached through a nested method call', function () {
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(NestedMethodModelSpreadResource::class), Comment::class);
        $props = collect($analyzer->analyze()->properties)->keyBy('name');

        expect($props->has('meta'))->toBeTrue()
            ->and($props['meta']['type'])->toBe('{ z: number; y: number }')
            ->and($props['meta']['type'])->not->toContain('email');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// A model-delegated resource carries its cast classes' own #[TsType(import:)] paths —
// ProfileSummaryResource
// ─────────────────────────────────────────────────────────────────────────────

describe('ResourceAstAnalyzer with ProfileSummaryResource — the model-delegated custom-import channel', function () {
    it("carries a cast class's #[TsType(import:)] path out on the analysis", function () {
        $analysis = resolve(AstEngine::class)->analyzeMethod(ProfileSummaryResource::class);
        $settings = collect($analysis->properties)->firstWhere('name', 'menu_settings');

        expect($settings['type'])->toBe('MenuSettingsType | null')
            ->and($analysis->customImports)->toBe(['@js/types/settings' => ['MenuSettingsType']]);
    });
});

// JsonResource::toArray() returns Model::toArray(): attributesToArray() writes the columns and the appended accessors,
// and relationsToArray() a loaded relation only, under its snake-cased name; exclude_hidden governs the visibility.
describe('whole-model delegation publishes what Model::toArray() writes', function () {
    $userColumns = [
        'id', 'name', 'email', 'email_verified_at', 'password', 'options', 'remember_token', 'created_at', 'updated_at',
        'role', 'membership_level', 'phone', 'avatar', 'bio', 'settings', 'last_login_at', 'last_login_ip',
    ];
    $userRelationKeys = [
        'profile', 'posts', 'comments', 'orders', 'addresses', 'primary_address', 'teams', 'owned_teams', 'images',
        'notifications', 'read_notifications', 'unread_notifications',
    ];

    it('keeps $hidden columns while exclude_hidden is off, and leaves out accessors the model does not append', function () {
        config()->set('ts-publish.models.exclude_hidden', false);
        $props = collect(resolve(AstEngine::class)->analyzeMethod(EmptyWithMixinResource::class)->properties)->keyBy('name');

        expect($props->keys()->all())->toContain('password', 'remember_token')
            ->not->toContain('initials')
            ->not->toContain('is_premium')
            ->and($props['email'])->toMatchArray(['type' => 'string', 'optional' => false]);
    });

    it('leaves out $hidden columns while exclude_hidden is on', function () {
        config()->set('ts-publish.models.exclude_hidden', true);
        $names = array_column(resolve(AstEngine::class)->analyzeMethod(EmptyWithMixinResource::class)->properties, 'name');

        expect($names)->not->toContain('password')
            ->not->toContain('remember_token');
    });

    it('publishes every column and relation past $visible while exclude_hidden is off', function () use ($userColumns, $userRelationKeys) {
        config()->set('ts-publish.models.exclude_hidden', false);
        $props = collect(resolve(AstEngine::class)->analyzeMethod(RelationVisibilityResource::class)->properties)->keyBy('name');

        expect($props->keys()->all())->toBe([...$userColumns, ...$userRelationKeys])
            ->and($props->where('optional', true)->keys()->all())->toBe($userRelationKeys);
    });

    it('keeps only what $visible names, a relation by its method name, while exclude_hidden is on', function () {
        config()->set('ts-publish.models.exclude_hidden', true);
        $props = collect(resolve(AstEngine::class)->analyzeMethod(RelationVisibilityResource::class)->properties)->keyBy('name');

        expect($props->keys()->all())->toBe(['id', 'owned_teams'])
            ->and($props['id'])->toMatchArray(['type' => 'number', 'optional' => false])
            ->and($props['owned_teams'])->toMatchArray(['type' => 'Team[]', 'optional' => true]);
    });

    it('publishes every relation optional, under the key relationsToArray() writes', function () {
        $props = collect(resolve(AstEngine::class)->analyzeMethod(EmptyWithMixinResource::class)->properties)->keyBy('name');

        expect($props['owned_teams'])->toMatchArray(['type' => 'Team[]', 'optional' => true])
            ->and($props['primary_address'])->toMatchArray(['type' => 'Address | null', 'optional' => true])
            ->and($props['posts'])->toMatchArray(['type' => 'Post[]', 'optional' => true])
            ->and($props->has('ownedTeams'))->toBeFalse();
    });

    it('keeps an appended accessor and drops one the model does not append', function () {
        $props = collect(resolve(AstEngine::class)->analyzeMethod(HandoverSummaryResource::class)->properties)->keyBy('name');

        expect($props->has('parties'))->toBeTrue()
            ->and($props->has('party'))->toBeFalse()
            ->and($props->has('audience'))->toBeFalse()
            ->and($props['crm_watchers']['optional'])->toBeTrue();
    });

    it('keeps the method name as the key while the model turns $snakeAttributes off', function () {
        $props = collect(resolve(AstEngine::class)->analyzeMethod(RelationKeyCaseResource::class)->properties)->keyBy('name');

        expect($props['ownedTeams'])->toMatchArray(['type' => 'Team[]', 'optional' => true])
            ->and($props->has('owned_teams'))->toBeFalse();
    });

    it('still publishes a relation and an accessor only() names, under the name it was given', function () {
        $props = collect(resolve(AstEngine::class)->analyzeMethod(UserOnlyRelationResource::class)->properties)->keyBy('name');

        expect($props['ownedTeams'])->toMatchArray(['type' => 'Team[]', 'optional' => false])
            ->and($props['initials'])->toMatchArray(['type' => 'string', 'optional' => false]);
    });

    // array_merge() lets a loaded relation overwrite the column under the same key, which is always written.
    it('publishes a relation keyed like a column once, required and typed with both', function () {
        $properties = collect(resolve(AstEngine::class)->analyzeMethod(ShippingAddressOrderResource::class)->properties);

        expect($properties->where('name', 'shipping_address')->values()->all())->toHaveCount(1)
            ->and($properties->firstWhere('name', 'shipping_address'))
            ->toMatchArray(['type' => 'string | Address | null', 'optional' => false])
            ->and($properties->contains('name', 'shippingAddress'))->toBeFalse();
    });

    it("reads a model whose toArray() is Eloquent's own as what it serializes", function () {
        $props = collect(resolve(AstEngine::class)->analyzeMethod(User::class, 'toArray', User::class)->properties)->keyBy('name');

        expect($props->has('initials'))->toBeFalse()
            ->and($props->has('ownedTeams'))->toBeFalse()
            ->and($props['owned_teams'])->toMatchArray(['type' => 'Team[]', 'optional' => true]);
    });

    it('reads a variable built on parent::toArray() with the relations optional', function () {
        $props = collect(resolve(AstEngine::class)->analyzeMethod(ReturnedParentTagResource::class)->properties)->keyBy('name');

        expect($props->keys()->all())
            ->toBe(['id', 'name', 'slug', 'color', 'created_at', 'updated_at', 'posts', 'products', 'extra'])
            ->and($props['posts'])->toMatchArray(['type' => 'Post[]', 'optional' => true])
            ->and($props['products'])->toMatchArray(['type' => 'Product[]', 'optional' => true])
            ->and($props['extra'])->toMatchArray(['type' => 'string', 'optional' => false]);
    });

    it('keeps a #[Hidden] column under the default exclude_hidden, and an #[Appends] accessor', function () {
        $props = collect(resolve(AstEngine::class)->analyzeMethod(Laravel13AttributesSummaryResource::class)->properties)
            ->mapWithKeys(fn (array $property): array => [$property['name'] => [$property['type'], $property['optional']]]);

        expect($props->all())->toBe([
            'id' => ['number', false],
            'name' => ['string', false],
            'secret_token' => ['string', false],
            'label' => ['string', false],
        ]);
    })->skip(fn () => ! version_compare(app()->version(), '13', '>='));
});

// ─────────────────────────────────────────────────────────────────────────────
// Every spread-method return branch counts, and its own @return shape types what the body could not
// ─────────────────────────────────────────────────────────────────────────────

test('spread methods merge every return branch and take unknown types from their own @return', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(PermissionsSpreadResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['permissions'])->toMatchArray(['type' => 'Record<string, boolean>', 'optional' => true])
        ->and($props['links'])->toMatchArray(['type' => '{ self: string; related: Record<string, { name: string }> }', 'optional' => true])
        ->and($props['main_label'])->toMatchArray(['type' => 'string', 'optional' => false])
        ->and($props['extra_label'])->toMatchArray(['type' => 'string', 'optional' => true]);
});

test('broadcastWith honours its own @return shape', function () {
    $props = collect(resolve(AstEngine::class)->analyzeMethod(DocblockShapedEvent::class, 'broadcastWith')->properties)->keyBy('name');

    expect($props['published_at']['type'])->toBe('string | null');
});

test('an interpolated key becomes a template-literal index signature', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(PermissionsSpreadResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['[key: `${string}_label`]'])->toMatchArray(['type' => 'string | undefined', 'optional' => false])
        ->and($props['primary_label']['type'])->toBe('string');
});

test('a concatenated key becomes a template-literal index signature', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(PermissionsSpreadResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['[key: `${string}_region`]'])->toMatchArray(['type' => 'string | undefined', 'optional' => false]);
});

test('a backslash in an interpolated key is written as two, so TypeScript reads the runtime text back', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(PermissionsSpreadResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['[key: `${string}\\\\unit`]'] ?? null)->toMatchArray(['type' => 'string | undefined', 'optional' => false]);
});

test('every backslash in an interpolated key\'s literal text is escaped, wherever it stands', function (string $name) {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(EscapedKeyResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props[$name] ?? null)->toMatchArray(['type' => 'string | undefined', 'optional' => false]);
})->with([
    'after a placeholder' => ['[key: `${string}\\\\unit`]'],
    'before a placeholder' => ['[key: `unit\\\\${string}`]'],
    'between placeholders' => ['[key: `${string}\\\\${string}`]'],
    'before a letter TypeScript would read as an escape' => ['[key: `b\\\\b${string}`]'],
    'two in a row' => ['[key: `${string}\\\\\\\\pair`]'],
    'ending the literal text' => ['[key: `${string}_end\\\\`]'],
    'before an escaped placeholder' => ['[key: `${string}\\\\\${x}`]'],
    'in a concatenated key' => ['[key: `${string}\\\\cat`]'],
    'a carriage return, which TypeScript would read as a line feed' => ['[key: `${string}\\r`]'],
]);

test('a spread method\'s #[TsCasts] key with the backslashes a single-quoted PHP string leaves retypes its signature', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(SignatureCastSpellingResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['[key: `${string}\\\\_mc`]']['type'] ?? null)->toBe('number')
        ->and($props->has('[key: `${string}\\_mc`]'))->toBeFalse();
});

test('a spread method\'s cast key holding a raw CR retypes its CR LF signature', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(RawCrCastResource::class), Post::class)->analyze()->properties);

    expect($props->pluck('type', 'name')->all())->toBe([
        "[key: `\${string}\\r\n`]" => 'string | undefined',
        "[key: `\${string}\\r\n_m`]" => 'number',
    ]);
});

test('an interpolated key the body cannot type takes its value type from the method @return', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(PermissionsSpreadResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['[key: `${string}_tag`]'])->toMatchArray(['type' => 'string | undefined', 'optional' => false]);
});

describe('SamePatternKeysResource — an index signature covers every same-pattern key a spread merges beside it', function () {
    beforeEach(function () {
        $this->properties = new ResourceAstAnalyzer(new ReflectionClass(SamePatternKeysResource::class), Post::class)->analyze()->properties;
        $this->props = collect($this->properties)->keyBy('name');
    });

    test('a docblock-filled signature takes in a named key it matches, which keeps its own type', function () {
        expect($this->props['[key: `${string}_tag`]'])->toMatchArray(['type' => 'string | number | undefined', 'optional' => false])
            ->and($this->props['price_tag'])->toMatchArray(['type' => 'number', 'optional' => false]);
    });

    test('a body-typed signature takes in a named key it matches', function () {
        expect($this->props['[key: `${string}_note`]'])->toMatchArray(['type' => 'string | number | undefined', 'optional' => false])
            ->and($this->props['count_note'])->toMatchArray(['type' => 'number', 'optional' => false]);
    });

    test('two signatures with one pattern become one, whose value unions both', function (string $name) {
        expect(collect($this->properties)->where('name', $name))->toHaveCount(1)
            ->and($this->props[$name])->toMatchArray(['type' => 'string | number | undefined', 'optional' => false]);
    })->with([
        'one filled from its docblock' => ['[key: `${string}_code`]'],
        'both typed by their bodies' => ['[key: `${string}_mark`]'],
    ]);
});

test('a same-pattern key that names a resource joins the signature, and one that nothing types leaves it as it was', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(SamePatternDeclinedResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['[key: `${string}_tag`]']['type'])->toBe('string | PostResource | undefined')
        ->and($props['main_tag']['type'])->toBe('PostResource')
        ->and($props['[key: `${string}_note`]']['type'])->toBe('string | undefined')
        ->and($props['main_note']['type'])->toBe('unknown');
});

describe('IndexSignatureConflictResource — a docblock-filled signature never conflicts with the keys beside it', function () {
    beforeEach(function () {
        $this->shape = fn (string $method) => collect(
            new ResourceAstAnalyzer(new ReflectionClass(IndexSignatureConflictResource::class), Post::class, $method)->analyze()->properties,
        )->keyBy('name');
    });

    test('a key a later literal replaces takes no part in the union', function () {
        $props = ($this->shape)('staleOverride');

        expect($props['[key: `${string}_tag`]']['type'])->toBe('string | number | undefined')
            ->and($props['main_tag']['type'])->toBe('number');
    });

    test('a fill goes back to the body type beside a key nothing types, and joins one a resource types', function (string $method, string $named, string $signature) {
        $props = ($this->shape)($method);

        expect($props['[key: `${string}_tag`]']['type'])->toBe($signature)
            ->and($props['main_tag']['type'])->toBe($named);
    })->with([
        'a key nothing types' => ['declinedKey', 'unknown', 'unknown | undefined'],
        'a resource-typed key' => ['declinedResourceKey', 'PostResource', 'string | PostResource | undefined'],
    ]);

    test('a filled signature takes in another whose pattern its own contains', function () {
        $props = ($this->shape)('nestedPatterns');

        expect($props['[key: `${string}_tag`]']['type'])->toBe('string | number | undefined')
            ->and($props['[key: `${string}_a_tag`]']['type'])->toBe('number | undefined');
    });

    test('a fill made after the merge still unions with the keys beside it', function (string $method) {
        $props = ($this->shape)($method);

        expect($props['[key: `${string}_tag`]']['type'])->toBe('string | number | undefined')
            ->and($props['price_tag']['type'])->toBe('number');
    })->with([
        'the analyzed method\'s own @return' => ['docblockAfterMerge'],
        'a spread method\'s own @return' => ['directSpread'],
    ]);

    test('a named key the method\'s own #[TsCasts] retypes joins the union with its cast type', function () {
        $props = ($this->shape)('castNamedKey');

        expect($props['[key: `${string}_tag`]']['type'])->toBe('string | number | undefined')
            ->and($props['main_tag']['type'])->toBe('number');
    });

    test('a key typed by string literals joins the union, since a literal needs no import', function () {
        $props = ($this->shape)('literalNamedKey');

        expect($props['[key: `${string}_tag`]']['type'])->toBe("string | 'x' | 'y' | undefined");
    });

    test('a signature the method\'s own #[TsCasts] types is never put back', function () {
        $props = ($this->shape)('castSignature');

        expect($props['[key: `${string}_tag`]']['type'])->toBe('string | number')
            ->and($props['main_tag']['type'])->toBe('Money');
    });

    test('keys an array_merge() of literals puts beside a filled signature still union with it', function () {
        $props = ($this->shape)('mergedShape');

        expect($props['[key: `${string}_tag`]']['type'])->toBe('string | number | undefined');
    });

    test('a key cast to a string literal holding a backslash joins the union, and keeps its own cast', function () {
        $props = ($this->shape)('escapedLiteralKey');

        expect($props['[key: `${string}_a_tag`]']['type'])->toBe("number | 'it\\'s | null | x' | undefined")
            ->and($props['state_a_tag']['type'])->toBe("'it\\'s | null | x'");
    });

    test('the union keeps its undefined arm beside a key whose shape names undefined only inside it', function () {
        $props = ($this->shape)('nestedBranches');

        expect($props['[key: `${string}_tag`]']['type'])
            ->toBe('string | { [key: `${string}_tag`]: string | undefined } | number | undefined')
            ->and($props['box_tag']['optional'])->toBeTrue()
            ->and($props['price_tag']['optional'])->toBeTrue();
    });
});

test('mergeReturnBranches() unions the body values beside the types, and keeps them only where they differ', function () {
    $branch = fn (string $type, ?string $bodyType = null): ResourceAnalysis => new ResourceAnalysis(properties: [[
        'name' => '[key: `${string}_tag`]',
        'type' => $type,
        'optional' => false,
        'description' => '',
        ...($bodyType === null ? [] : ['bodyType' => $bodyType]),
    ]]);
    $analyzer = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class);

    $filled = $analyzer->mergeReturnBranches([
        $branch('string | undefined', 'unknown | undefined'),
        $branch('number | undefined'),
    ]);
    $plain = $analyzer->mergeReturnBranches([$branch('string | undefined'), $branch('number | undefined')]);

    expect($filled->properties[0])->toMatchArray(['type' => 'string | undefined | number', 'bodyType' => 'unknown | undefined | number'])
        ->and($plain->properties[0])->not->toHaveKey('bodyType');
});

// A key a branch lacks leaves a held value there, while a value any branch removes takes the key with it.
test('mergeReturnBranches() marks a key a branch lacks absent, and keeps a value a branch removes removed', function () {
    $entry = fn (string $name, array $facts = []): array => [
        'name' => $name, 'type' => 'string', 'optional' => $facts !== [], 'description' => '', ...$facts,
    ];
    $merged = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->mergeReturnBranches([
        new ResourceAnalysis(properties: [
            $entry('both'), $entry('one'), $entry('when', ['removed' => true]), $entry('[key: string]', ['removed' => true]),
        ]),
        new ResourceAnalysis(properties: [$entry('both'), $entry('when', ['absent' => true]), $entry('[key: string]')]),
    ]);

    expect(array_map(
        static fn (array $property): array => array_intersect_key($property, ['optional' => true, 'absent' => true, 'removed' => true]),
        array_column($merged->properties, null, 'name'),
    ))->toBe([
        'both' => ['optional' => false],
        'one' => ['optional' => true, 'absent' => true],
        'when' => ['optional' => true, 'absent' => true, 'removed' => true],
        '[key: string]' => ['optional' => false],
    ]);
});

/**
 * Branches setting `either`, each a type and the token slots a declaration recorded for it, if any.
 *
 * @param  list<array{string, list<class-string|null>|null}>  $branches
 */
function slottedBranches(array $branches, bool $drops = false): ResourceAnalysis
{
    $analyses = array_map(function (array $branch): ResourceAnalysis {
        $analysis = new ResourceAnalysis(properties: [['name' => 'either', 'type' => $branch[0], 'optional' => false, 'description' => '']]);

        if ($branch[1] !== null) {
            $analysis->declaredTokenFqcns = ['either' => $branch[1]];
            $analysis->inlineModelFqcns = ['either' => [User::class]];
        }

        return $analysis;
    }, $branches);

    return new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->mergeReturnBranches($analyses, $drops);
}

test('mergeReturnBranches() joins a key\'s declared token slots where no other branch spells their names unalike', function (array $branches, bool $drops, string $type, array $slots) {
    $merged = slottedBranches($branches, $drops);

    expect($merged->properties[0]['type'])->toBe($type)
        ->and($merged->declaredTokenFqcns)->toBe($slots === [] ? [] : ['either' => $slots]);
})->with([
    'alike' => [[['User | User', [null, User::class]], ['User | User', [null, User::class]]], false, 'User | User', [null, User::class]],
    'beside a string' => [[['User | User', [null, User::class]], ['string', null]], false, 'User | User | string', [null, User::class]],
    'a string first' => [[['string', null], ['User | User', [null, User::class]]], false, 'string | User | User', [null, User::class]],
    'beside a null' => [[['User | User', [null, User::class]], ['null', null]], false, 'User | User | null', [null, User::class]],
    'after a literal spelling the name' => [[["{ kind: 'User' }", null], ['User | User', [null, User::class]]], false, "{ kind: 'User' } | User | User", [null, null, User::class]],
    'beside a declared text spelling the name only in a literal' => [[["{ kind: 'User'; p: Post }", [Post::class]], ['User | User', [null, User::class]]], false, "{ kind: 'User'; p: Post } | User | User", [null, Post::class, null, User::class]],
    'an arm holding an override then another class, beside a null' => [[['{ a: User; p: Post } | User', [null, Post::class, User::class]], ['null', null]], false, '{ a: User; p: Post } | User | null', [null, Post::class, User::class]],
    'an arm holding an override then another class, after a literal' => [[["{ kind: 'User' }", null], ['{ a: User; p: Post } | User', [null, Post::class, User::class]]], false, "{ kind: 'User' } | { a: User; p: Post } | User", [null, null, Post::class, User::class]],
    'beside a dropped unknown' => [[['User | User', [null, User::class]], ['unknown', null]], true, 'User | User', [null, User::class]],
    'beside a kept unknown' => [[['User | User', [null, User::class]], ['unknown', null]], false, 'unknown', []],
    'two unalike' => [[['User | User', [null, User::class]], ['User', [User::class]]], false, 'unknown', []],
    'two unalike, both dropped' => [[['User | User', [null, User::class]], ['User', [User::class]]], true, 'unknown', []],
    'a plain branch spelling the name' => [[['User | User', [null, User::class]], ['User', null]], false, 'unknown', []],
    'a plain branch spelling the name, the fill dropped' => [[['User | User', [null, User::class]], ['User', null]], true, 'User', []],
]);

test('mergeReturnBranches() forgets the classes of a key whose branches spell its declared names unalike', function (bool $drops) {
    $merged = slottedBranches([['User | User', [null, User::class]], ['User', [User::class]]], $drops);

    expect($merged->inlineModelFqcns)->toBe([])
        ->and(slottedBranches([['User | User', [null, User::class]], ['string', null]], $drops)->inlineModelFqcns)
        ->toBe(['either' => [User::class]])
        ->and(slottedBranches([['User | User', [null, User::class]], ['User', null]], $drops)->inlineModelFqcns)
        ->toBe([]);
})->with(['a strict join' => [false], 'a dropping join' => [true]]);

// merge()/mergeWhen() call their closure with no argument, so a parameter holds its default, never the outer local.
test('a merge closure parameter owns its name and holds its default', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(MergeParameterShadowResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['outer_title']['type'])->toBe('string')
        ->and($props['merged_shadow']['type'])->toBe('null')
        ->and($props['merged_default']['type'])->toBe('number')
        ->and($props['merged_loop']['type'])->toBe('null')
        ->and($props['merged_list']['type'])->toBe('string[]')
        ->and($props['title_after']['type'])->toBe('string');
});

test('a spread helper\'s `@return` publishes its literal types, and each union arm once', function (string $key, string $type) {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(LiteralSpreadPostResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props[$key]['type'])->toBe($type);
})->with([
    'single-quoted strings' => ['mode', "'draft' | 'live'"],
    'double-quoted strings' => ['quoted', "'draft' | 'live'"],
    'an escaped quote' => ['escaped', "'it\\'s'"],
    'ints' => ['level', '1 | 2 | 3'],
    'negative ints' => ['sign', '-1 | 0 | 1'],
    'a float' => ['ratio', '1.5'],
    'literals and null' => ['maybe', "'draft' | 'live' | null"],
    'a literal and a scalar' => ['mixed', "'a' | number"],
    'two arms typed alike' => ['amount', 'number'],
    'a name no class answers to' => ['custom', 'CustomObject'],
    'a class the shape cannot import' => ['text', 'unknown'],
    'an unimported interface of the same namespace' => ['captioned', 'unknown'],
    'an unimported trait of the same namespace' => ['labelled', 'unknown'],
    'a quoted key spaced before its optional marker' => ['quoted-key', "'a' | 'b'"],
]);

test('a helper declaring a list shape publishes the tuple, whether or not the resource preserves keys', function (string $resource) {
    $props = collect(resolve(AstEngine::class)->analyze($resource, 'toArray', Post::class)->properties)->keyBy('name');

    expect($props['pair']['type'])->toBe('[number, string]');
})->with([
    'a re-indexing resource' => [DeclaredTupleHelperResource::class],
    'a resource that preserves keys' => [KeptDeclaredTupleHelperResource::class],
]);

test('a call whose `@return` is conditional keeps its first-token reading', function () {
    $props = collect(resolve(AstEngine::class)->analyze(DeclaredTupleHelperResource::class, 'toArray', Post::class)->properties)->keyBy('name');

    expect($props['title_first']['type'])->toBe('string');
});

test('toArray()\'s own `@return` types its literals but never ships a class name its file does not import', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(DocShapePostResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['author']['type'])->toBe('unknown')
        ->and($props['mode']['type'])->toBe("'draft' | 'live'");
});

test('a spread helper\'s branches drop the values they cannot type, as a ternary drops an arm', function (string $key, string $type) {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(BranchedSpreadPostResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props[$key]['type'])->toBe($type);
})->with([
    'a typed branch and an untypable one' => ['label', 'string'],
    'untypable in every branch' => ['opaque', 'unknown'],
    'only null left once the untypable branch drops' => ['nothing', 'unknown'],
]);

test('only a spread helper\'s branches and a merge call\'s sides drop an untypable value; other merges stay unknown', function () {
    $branch = fn (string $type): ResourceAnalysis => new ResourceAnalysis(properties: [['name' => 'label', 'type' => $type, 'optional' => false, 'description' => '']]);
    $analyzer = new ResourceAstAnalyzer(new ReflectionClass(BranchedSpreadPostResource::class), Post::class);

    expect($analyzer->mergeReturnBranches([$branch('string'), $branch('unknown')])->properties[0]['type'])->toBe('unknown')
        ->and($analyzer->mergeReturnBranches([$branch('string'), $branch('unknown')], dropsUntypedBranches: true)->properties[0]['type'])->toBe('string')
        ->and($analyzer->mergeReturnBranches([$branch('null'), $branch('unknown')], dropsUntypedBranches: true)->properties[0]['type'])->toBe('unknown')
        ->and($analyzer->mergeReturnBranches([$branch('null'), $branch('unknown')], dropsUntypedBranches: true, keepsLoneNull: true)->properties[0]['type'])->toBe('null');
});

// A `timestamp` cast holds the Unix integer, so a Carbon method on it is no Carbon call: Laravel throws on `format()`.
it('reflects a Carbon method on a date cast, never on a timestamp cast', function (string $php, string $type) {
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), ReceiverAttributeBaseModel::class);

    expect(new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), ReceiverAttributeBaseModel::class, 'toArray', null, $scope)
        ->resolve($expr)['type'])->toBe($type);
})->with([
    'an immutable_datetime cast' => ['$this->published_at->format("Y")', 'string'],
    'a timestamp cast' => ['$this->deleted_at->format("Y")', 'unknown'],
    'the timestamp cast itself' => ['$this->deleted_at', 'number | null'],
]);

// Printed bare, `[key: string]` would type every other key (TS2411) and the `\_x` text would sit beside the real
// `\\_x` signature (TS2413); a literal key is never a signature, so it is left out.
it('a literal key whose text reads as an index signature is left out with a warning, and the real signature stays', function () {
    AnalysisWarnings::reset();

    $properties = new ResourceTransformer(SignatureTextKeyResource::class)->properties;

    expect(array_keys($properties))->toBe(['id', '[key: `${string}\\\\_x`]'])
        ->and($properties['[key: `${string}\\\\_x`]']['type'])->toBe('string | undefined')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The key "[key: string]" reads as an index signature, so it is left out; rename it.',
            'The key "[key: `${string}\\_x`]" reads as an index signature, so it is left out; rename it.',
            'The key "[key: number]" reads as an index signature, so it is left out; rename it.',
        ])
        ->and(array_unique(array_column(AnalysisWarnings::all(), 'subject')))->toBe([SignatureTextKeyResource::class]);

    AnalysisWarnings::reset();
});

// A nested signature prints bare, so a nested literal key spelled like one must be left out as a top-level one is.
it('leaves out a nested literal key that reads as an index signature', function () {
    AnalysisWarnings::reset();

    $properties = new ResourceTransformer(NestedSignatureTextKeyResource::class)->properties;

    expect($properties['box']['type'])->toBe('{ x: number }')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The key "[key: string]" reads as an index signature, so it is left out; rename it.',
        ]);

    AnalysisWarnings::reset();
});

// A constant's text is a literal key too, so one spelled like a signature is left out as a written one is.
it('leaves out a constant key whose text reads as an index signature', function () {
    AnalysisWarnings::reset();

    $properties = new ResourceTransformer(SignatureTextConstantKeyResource::class)->properties;

    expect(array_keys($properties))->toBe(['x'])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The key "[key: string]" reads as an index signature, so it is left out; rename it.',
        ]);

    AnalysisWarnings::reset();
});

// Every reader of a key the array names twice reads its last entry, so the method's cast must retype each one.
test('a toArray() cast retypes every entry of a key the returned array names twice', function () {
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(DuplicateKeyCastResource::class), Post::class)->analyze();

    expect(array_column($analysis->properties, 'type', 'name'))->toBe(['state' => "'draft' | 'published'", 'title' => 'string'])
        ->and(new ResourceTransformer(DuplicateKeyCastResource::class)->properties['state']['type'])->toBe("'draft' | 'published'");
});

test('a cast key that spells more than one index signature warns, retypes none and adds the key as it does any other', function () {
    AnalysisWarnings::reset();

    $properties = new ResourceTransformer(AmbiguousSpellingResource::class)->properties;

    expect(array_column($properties, 'type'))->toBe(['number', 'number | undefined', 'number | undefined', 'string'])
        ->and(AnalysisWarnings::all())->toBe([
            [
                'subject' => AmbiguousSpellingResource::class,
                'message' => 'The #[TsCasts] key "[key: `${string}\\\\r`]" spells more than one index signature, so it retypes none; cast each by its exact name.',
            ],
            [
                'subject' => AmbiguousSpellingResource::class,
                'message' => 'The key "[key: `${string}\\\\\\\\r`]" does not fit the type a #[TsCasts] gives the index signature "[key: `${string}\\\\r`]" it matches; widen that cast to admit the key, or rename the key out of the pattern.',
            ],
        ]);

    AnalysisWarnings::reset();
});

test('a toArray() cast key that spells more than one index signature warns once for the resource', function () {
    AnalysisWarnings::reset();

    new ResourceTransformer(AmbiguousMethodSpellingResource::class);

    expect(AnalysisWarnings::all())->toBe([[
        'subject' => AmbiguousMethodSpellingResource::class,
        'message' => 'The #[TsCasts] key "[key: `${string}\\\\r`]" spells more than one index signature, so it retypes none; cast each by its exact name.',
    ]]);

    AnalysisWarnings::reset();
});

test('a model cast key that spells more than one index signature warns once for the resource', function () {
    AnalysisWarnings::reset();

    new ResourceTransformer(AmbiguousModelCastResource::class);

    expect(AnalysisWarnings::all())->toBe([[
        'subject' => AmbiguousModelCastResource::class,
        'message' => 'The #[TsCasts] key "[key: `${string}\\\\r`]" spells more than one index signature, so it retypes none; cast each by its exact name.',
    ]]);

    AnalysisWarnings::reset();
});

describe('a cast across its locations', function () {
    test('a casts() spelling of a signature outranks the class\'s exact name', function () {
        expect(new ResourceTransformer(SpellingsAcrossLocationsResource::class)->properties['[key: `${string}\\\\_x`]']['type'])
            ->toBe('number');
    });

    // The fit joins the toArray() cast and the class casts on the key, so each must reach it under the published name.
    test('a method cast and the class casts for one signature reach the fit as one entry, under its published key', function () {
        $transformer = new class(SpellingsAcrossLocationsResource::class) extends ResourceTransformer
        {
            /** @return array<string, array{type: string, import: string|null}> */
            public function exposedCastsInForce(): array
            {
                return $this->castsInForce;
            }
        };

        expect($transformer->exposedCastsInForce())->toBe(['[key: `${string}\\\\_x`]' => ['type' => 'number', 'import' => null]]);
    });

    test('a numeric cast key from a spread helper reaches the parent analysis on its own key', function () {
        $analysis = new ResourceAstAnalyzer(new ReflectionClass(NumericCastSpreadResource::class), Post::class)->analyze();

        expect($analysis->casts)->toBe([42 => ['type' => 'boolean', 'import' => null]]);
    });
});

test('a keyless list literal publishes the list it encodes as, with the imports its elements name', function () {
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(HandoverListResource::class), Handover::class)->analyze();

    expect(collect($analysis->properties)->pluck('type', 'name')->all())->toBe([
        'stages' => 'string[]',
        'stamps' => '(number | string | null)[]',
        'lanes' => 'number[]',
        'route' => '{ stops: string[]; hops: number }',
        'empty' => 'never[]',
        'stops' => 'string[]',
        'statuses' => 'OrderStatusType[]',
        'senders' => '(UserResource | null)[]',
        'legs' => '({ from: string; to: string } | { from: string; to: number })[]',
        'grid' => 'number[][]',
        'flags' => 'string[]',
        'opaque' => 'unknown[]',
        'collected' => '(number | string | null)[]',
    ])->and($analysis->inlineEnumFqcns['statuses'] ?? [])->toBe([OrderStatus::class])
        ->and($analysis->inlineResourceFqcns['senders'] ?? [])->toBe([UserResource::class]);
});

// #76: a member per enum where two share a name, each queued in the order the type spells them.
test('a union of two same-named enums keeps a member and a queue entry per enum, in token order', function (string $php, string $type) {
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
    $result = new ResourceAstAnalyzer(new ReflectionClass(WarehouseResource::class), Warehouse::class)->resolve($expr);

    expect($result['type'])->toBe($type)
        ->and($result['embeddedEnumFqcns'] ?? null)->toBe([Status::class, CrmStatus::class])
        ->and($result)->not->toHaveKey('directEnumFqcn');
})->with([
    'a shape beside a read' => ['$this->id > 0 ? ["s" => $this->status] : $this->current_crm_status', '{ s: StatusType | null } | StatusType | null'],
    'two reads' => ['$this->id > 0 ? $this->status : $this->current_crm_status', 'StatusType | StatusType | null'],
]);

// A wrap's const rides its own queue, so a union holding one reads the enums beside it by class too (#76, #108): each
// arm keeps its member, and nested_mixed's `o` names the app enum it reads, as nested_reads' does.
test('a union holding an enum resource beside two same-named enums reads each by class', function () {
    expect(array_map(fn (array $property): string => $property['type'], new ResourceTransformer(EnumWrapBesideSharedNameResource::class)->properties))
        ->toBe([
            'mixed' => 'AsEnum<typeof WorkbenchStatus> | WorkbenchStatusType | CrmStatusType | null',
            'nested_mixed' => '{ m: AsEnum<typeof WorkbenchStatus> | WorkbenchStatusType | CrmStatusType | null; n: CrmStatusType | null; o: WorkbenchStatusType | null }',
            'nested_reads' => '{ m: WorkbenchStatusType | CrmStatusType | null; n: CrmStatusType | null; o: WorkbenchStatusType | null }',
        ]);
});

// JsonResource::filter() sends a resource around null as null, so a short ternary over one keeps both arms here, in a
// helper's body the resource reads too, a share middleware's included: only a read for Inertia drops the other arm.
test('a short ternary over a resource it builds keeps both arms in an API resource', function () {
    $user = (new User)->forceFill(['id' => 7, 'name' => 'Ada', 'email' => 'ada@example.com']);
    $filled = Request::create('/', 'GET', ['s' => 1]);
    $filled->merge(['u' => $user]);
    $full = sentAsJson(new CheckedResourceElvisResource(null)->resolve($filled));
    $empty = sentAsJson(new CheckedResourceElvisResource(null)->resolve(Request::create('/')));

    expect(resourceProps(CheckedResourceElvisResource::class))->toBe([
        'made' => 'AsEnum<typeof Status> | StatusType',
        'built' => 'AsEnum<typeof Status> | null',
        'tryFrom' => 'AsEnum<typeof Status> | null',
        'user' => 'UserResource | null',
        'helperTryFrom' => 'AsEnum<typeof Status> | null',
        'helperUser' => 'UserResource | null',
        'helperInst' => 'AsEnum<typeof Status> | null',
        'mwTryFrom' => 'AsEnum<typeof Status> | null',
        'mwUser' => 'UserResource | null',
    ])->and([$full->made->name, $full->built->name, $full->tryFrom->name, $full->user->name])
        ->toBe([Status::Draft->name, Status::Draft->name, Status::Published->name, 'Ada'])
        ->and([$full->helperTryFrom->name, $full->helperUser->name, $full->helperInst->name])
        ->toBe([Status::Published->name, 'Ada', Status::Published->name])
        ->and([$full->mwTryFrom->name, $full->mwUser->name])->toBe([Status::Published->name, 'Ada'])
        ->and([$empty->tryFrom, $empty->user, $empty->helperTryFrom, $empty->helperUser, $empty->helperInst])
        ->toBe([null, null, null, null, null])
        ->and([$empty->mwTryFrom, $empty->mwUser])->toBe([null, null]);
});

// Inertia sends a resource's toArray() it reads through resolve() filtered, as here, so a short ternary there, and in
// each helper that body reads, keeps the null filter() sends, as the resource's own reading does.
test('a short ternary keeps both arms in a resource body Inertia reads', function () {
    $keys = array_flip(['built', 'tryFrom', 'helperTryFrom', 'helperInst', 'mwTryFrom']);
    $read = fn (Reading $reading): array => array_intersect_key(array_column(
        resolve(AstEngine::class)->analyzeMethod(CheckedResourceElvisResource::class, reading: $reading)->properties,
        'type',
        'name',
    ), $keys);
    $empty = sentAsJson(new CheckedResourceElvisResource(null)->resolve(Request::create('/')));

    expect($read(Reading::Inertia))->toBe(array_fill_keys(array_keys($keys), 'AsEnum<typeof Status> | null'))
        ->and($read(Reading::Inertia))->toBe($read(Reading::Encoded))
        ->and([$empty->tryFrom, $empty->helperTryFrom, $empty->helperInst, $empty->mwTryFrom])->toBe([null, null, null, null]);
});

// The body fallback reads a plain backed case as the value it sends, which its enum's type is vaguer than.
test('an enum case in a vague helper\'s body fallback publishes the value it sends, beside its typed siblings', function () {
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(EnumCaseShapeHelperResource::class), Post::class)->analyze();

    expect(collect($analysis->properties)->pluck('type', 'name')->all())->toBe(['shape' => '{ s: 0; n: number }'])
        ->and(sentAsJson(new EnumCaseShapeHelperResource(null)->resolve(request()))->shape)->s->toBe(0)->n->toBe(1);
});

// json_encode() writes a JsonSerializable case's jsonSerialize(), so its value is not what the shape sends.
test('a JsonSerializable enum\'s case in a vague helper\'s body fallback stays unknown', function () {
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(JsonSerializableEnumCaseHelperResource::class), Post::class)->analyze();

    expect(collect($analysis->properties)->pluck('type', 'name')->all())->toBe(['shape' => '{ t: unknown }'])
        ->and(sentAsJson(new JsonSerializableEnumCaseHelperResource(null)->resolve(request()))->shape->t)
        ->tier->toBe('gold')->label->toBe('Gold');
});

test('a list of an enum case beside a read of the same enum publishes one element type, queued once per token', function () {
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(PostEnumCaseResource::class), Post::class)->analyze();

    expect(collect($analysis->properties)->pluck('type', 'name')->all()['case_list'])->toBe('StatusType[]')
        ->and($analysis->inlineEnumFqcns['case_list'] ?? [])->toBe([Status::class]);
});

test('+ on arrays publishes the array union in value position and as a whole return', function () {
    $value = new ResourceAstAnalyzer(new ReflectionClass(HandoverUnionResource::class), Handover::class)->analyze();
    $whole = new ResourceAstAnalyzer(new ReflectionClass(HandoverDefaultsResource::class), Handover::class)->analyze();

    expect(collect($value->properties)->pluck('type', 'name')->all())->toBe([
        'with_defaults' => '{ note: string; id: number; sender_id: number | null }',
        'override' => '{ code: string; lane: number }',
        'lanes' => 'number[]',
        'chained' => '{ a: number; b: string; c: boolean }',
        'total' => 'number',
    ])->and(collect($whole->properties)->pluck('type', 'name')->all())->toBe([
        'id' => 'number',
        'sender_id' => 'number | null',
        'note' => 'string',
    ]);
});

// Review Focus 4: the parent's keys win a key both sides set, as `+=` keeps them.
test('+ after a parent call publishes every parent key, the parent winning a key both set', function () {
    $parent = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->analyze();
    $union = new ResourceAstAnalyzer(new ReflectionClass(PostParentUnionResource::class), Post::class)->analyze();
    $parentTypes = collect($parent->properties)->pluck('type', 'name')->all();

    expect(collect($union->properties)->pluck('type', 'name')->all())->toBe([...$parentTypes, 'extra' => 'number'])
        ->and($parentTypes['id'])->toBe('number');
});

test('a variable built from + is read whole beside a literal return, so only the keys both set stay required', function () {
    $analysis = new ResourceAstAnalyzer(new ReflectionClass(PostParentUnionVariableResource::class), Post::class)->analyze();
    $optional = collect($analysis->properties)->pluck('optional', 'name');

    expect($optional['id'])->toBeFalse()
        ->and($optional['title'])->toBeTrue()
        ->and($optional['extra'])->toBeTrue();
});

/**
 * Each analyzed key of a resource as its type, the name suffixed with `?` when the key is optional.
 *
 * @param  class-string  $resource
 * @param  class-string  $model
 * @return array<string, string>
 */
function resourceKeyTypes(string $resource, string $model): array
{
    $keys = [];

    foreach (new ResourceAstAnalyzer(new ReflectionClass($resource), $model)->analyze()->properties as $property) {
        $keys[$property['name'].($property['optional'] ? '?' : '')] = $property['type'];
    }

    return $keys;
}

it('keeps a key optional when a MissingValue can pass through ??, a when*() default, a ternary or a match', function () {
    expect(resourceKeyTypes(MissingThroughOperatorsResource::class, Post::class))->toMatchArray([
        'local_loaded_coalesce?' => 'User | string',
        'declared_coalesce?' => 'User | string',
        'local_when_coalesce?' => 'string',
        'local_has_coalesce?' => 'string',
        'direct_coalesce?' => 'User | string',
        'coalesce_right_missing' => 'string | User',
        'null_left_coalesce?' => 'User',
        'when_wrap?' => 'User',
        'when_wrap_default?' => 'User | string',
        'when_true_default?' => 'User | string',
        'unless_wrap_default?' => 'User | string',
        'when_missing_default?' => 'string | User',
        'when_closure_default?' => 'User | string',
        'when_local_default?' => 'User | string',
        'when_not_null_default?' => 'User | string',
        'nested' => '{ inner?: User }',
        'nested_coalesce' => '{ inner?: User | string }',
        'ternary?' => 'User | string',
        'match?' => 'User | string',
        'kept' => 'number',
    ]);
});

it('publishes required only keys that Laravel sends over an unloaded relation', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Hello']);
    $sent = [
        ...new MissingThroughOperatorsResource($post)->resolve(Request::create('/', 'GET', ['flag' => '0'])),
        ...new MissingThroughOperatorsResource($post)->resolve(Request::create('/', 'GET', ['flag' => '1'])),
    ];

    foreach (resourceKeyTypes(MissingThroughOperatorsResource::class, Post::class) as $key => $type) {
        if (! str_ends_with($key, '?') && ! in_array($key, ['nested', 'nested_coalesce'], true)) {
            expect($sent)->toHaveKey($key);
        }
    }

    $post->setRelation('author', new User);

    expect(new MissingThroughOperatorsResource($post)->resolve(Request::create('/', 'GET', ['flag' => '1'])))
        ->toHaveKey('when_wrap_default');
});

// Laravel sends none of the types these locals held before the rewrite; `shadowed`'s closure writes only its parameter.
it('unbinds a local a catch, a by-reference argument, unset(), static or global rewrites', function () {
    expect(resourceKeyTypes(UnseenWritesResource::class, Post::class))->toBe([
        'caught' => 'unknown',
        'declared_caught' => 'unknown',
        'matches' => 'string[]',
        'sorted' => 'unknown',
        'static_filled' => 'unknown',
        'instance_filled' => 'unknown',
        'gone' => 'null',
        'counter' => 'unknown',
        'glob' => 'unknown',
        'by_ref_loop' => 'unknown',
        'shadowed' => 'string',
        'doubled' => 'number[]',
        'arrow_shadowed' => 'string',
        'mapped' => 'number[]',
        'key' => 'string',
        'field' => 'string',
        'items' => 'number[]',
        'author' => 'User',
    ]);

    // The fixture throws as a whole, so the list of strings preg_match() writes is checked on its own statement.
    preg_match('/(H)(e)/', 'Hello', $matches);
    preg_match('/(H)(e)/', 'Bye', $unmatched);

    expect($matches)->toBe(['He', 'H', 'e'])
        ->and($unmatched)->toBe([]);
});

it('keeps a local across a by-reference built-in that leaves its value in a form that keeps its type', function (string $key, string $type) {
    expect(publishedResourceKeyTypes(LocalVarByReferenceResource::class, Post::class)[$key] ?? null)->toBe($type);
})->with([
    'sort() of a list' => ['sorted', 'string[]'],
    'rsort() of a list' => ['reversed', 'number[]'],
    'usort() of a list' => ['user_sorted', 'string[]'],
    'sort() of a plucked list' => ['plucked', 'string[]'],
    'ksort() of an object' => ['key_sorted', '{ b: number; a: number }'],
    'ksort() of a list' => ['key_sorted_list', 'string[]'],
    'uksort() of an object' => ['user_key_sorted', '{ b: number; a: number }'],
    'krsort() of an object' => ['reverse_key_sorted', '{ a: number; b: number }'],
    'asort() of an object' => ['value_sorted', '{ b: number; a: number }'],
    'arsort() of an object' => ['reverse_value_sorted', '{ a: number; b: number }'],
    'uasort() of an object' => ['user_value_sorted', '{ b: number; a: number }'],
    'natsort() of an object' => ['natural_sorted', '{ b: string; a: string }'],
    'natcasesort() of an object' => ['natural_case_sorted', '{ b: string; a: string }'],
    'str_replace()\'s count' => ['replaced_count', 'number'],
    'str_ireplace()\'s count' => ['case_replaced_count', 'number'],
    'preg_replace()\'s count' => ['pattern_count', 'number'],
    'preg_replace_callback()\'s count' => ['callback_count', 'number'],
    'array_push() of the element type' => ['pushed', 'string[]'],
    'array_unshift() of the element type' => ['unshifted', 'string[]'],
    'array_walk() incrementing each element' => ['walked', '{ x: number }'],
    'array_walk() writing the element type' => ['walked_list', 'string[]'],
    'array_walk() by value' => ['read_only_walk', '{ b: number }'],
    'array_walk_recursive() incrementing each leaf' => ['walked_nested', '{ a: { b: number } }'],
    'sort() of a list member' => ['sorted_member', '{ x: number[] }'],
    'sort() of a nested list member' => ['nested_sorted_member', '{ x: { y: number[] } }'],
    'ksort() of an object member' => ['key_sorted_member', '{ x: { b: number; a: number } }'],
    'a by-reference foreach writing the element type' => ['looped', 'string[]'],
    'array_pop() of a list' => ['popped', 'string[]'],
    'array_shift() of a list' => ['shifted', 'string[]'],
    'array_splice() of a list with its element type' => ['spliced', 'string[]'],
    'asort() of a list, which the resource re-indexes' => ['value_sorted_list', 'string[]'],
    'asort() of a list member, which the resource re-indexes' => ['value_sorted_member', '{ x: string[] }'],
    'asort() of a list member beside a collection, which keeps its keys' => ['mixed_member', '{ x: string[]; c: { "3": string } }'],
    'asort() of a docblock tuple, re-indexed in sorted order' => ['sorted_tuple', '(string | number)[]'],
    'array_walk() writing each key' => ['walked_keys', '{ a: string }'],
    'array_walk() reading an import' => ['walked_import', 'string[]'],
    'a by-reference foreach whose element is written only before it' => ['pre_written_loop', 'string[]'],
    'array_walk() appending to each string' => ['concat_walked', 'string[]'],
    'array_walk() adding to each number' => ['plus_walked', 'number[]'],
    'a copy taken before sort() reshapes the original' => ['copied_before_sort', '{ k: number }'],
    'a copy taken after sort() of a list' => ['list_copied_after_sort', 'string[]'],
]);

it('sends the type a local a by-reference built-in keeps publishes', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana']);
    $comment = new Comment;
    $comment->forceFill(['content' => 'x']);
    $post->setRelation('comments', new EloquentCollection([$comment]));

    $sent = json_decode((string) json_encode(new LocalVarByReferenceResource($post)->resolve(Request::create('/'))), true);

    expect(json_encode($sent))->toBe(json_encode([
        'sorted' => ['a', 'b'],
        'reversed' => [3, 2, 1],
        'user_sorted' => ['a', 'b'],
        'plucked' => ['x'],
        'key_sorted' => ['a' => 2, 'b' => 1],
        'key_sorted_list' => ['b', 'a'],
        'user_key_sorted' => ['a' => 2, 'b' => 1],
        'reverse_key_sorted' => ['b' => 2, 'a' => 1],
        'value_sorted' => ['a' => 1, 'b' => 2],
        'reverse_value_sorted' => ['b' => 2, 'a' => 1],
        'user_value_sorted' => ['a' => 1, 'b' => 2],
        'natural_sorted' => ['a' => 'img10', 'b' => 'img12'],
        'natural_case_sorted' => ['a' => 'img10', 'b' => 'IMG12'],
        'replaced_count' => 3,
        'case_replaced_count' => 3,
        'pattern_count' => 3,
        'callback_count' => 3,
        'pushed' => ['a', 'b'],
        'unshifted' => ['a', 'b'],
        'walked' => ['x' => 2],
        'walked_list' => ['A', 'B'],
        'read_only_walk' => ['b' => 1],
        'walked_nested' => ['a' => ['b' => 2]],
        'sorted_member' => ['x' => [1, 3]],
        'nested_sorted_member' => ['x' => ['y' => [1, 2]]],
        'key_sorted_member' => ['x' => ['a' => 2, 'b' => 1]],
        'looped' => ['a', 'b'],
        'popped' => ['a'],
        'shifted' => ['b'],
        'spliced' => ['a', 'z'],
        'value_sorted_list' => ['a', 'b'],
        'value_sorted_member' => ['x' => ['a', 'b']],
        'mixed_member' => ['x' => ['a', 'b'], 'c' => [3 => 'a']],
        'sorted_tuple' => [1, 'b'],
        'walked_keys' => ['a' => 'a'],
        'walked_import' => ['!', '!'],
        'pre_written_loop' => ['a', 'b'],
        'concat_walked' => ['a!', 'b!'],
        'plus_walked' => [2, 3],
        'copied_before_sort' => ['k' => 1],
        'list_copied_after_sort' => ['a', 'b'],
    ]));
});

// O7: Laravel sends none of the types these locals were bound to, so each reads unknown but the contrasts. A resource
// re-indexes a list a key-keeping sort reorders; shuffle() keeps a list, out of the workbench by preset.
it('leaves unknown a local a by-reference built-in reshapes, or writes with a value the scan cannot follow', function () {
    expect(publishedResourceKeyTypes(ByReferenceReshapedResource::class, Post::class))->toBe([
        'object_sorted' => 'unknown',
        'list_value_sorted' => 'string[]',
        'list_reverse_key_sorted' => 'string[]',
        'pushed_other' => 'unknown',
        'pushed_object' => 'unknown',
        'pushed_unpacked' => 'unknown',
        'counted_string' => 'unknown',
        'walked_other' => 'unknown',
        'walked_key' => 'unknown',
        'walked_named' => 'unknown',
        'looped_other' => 'unknown',
        'matched' => 'string[]',
        'object_member_sorted' => 'unknown',
        'dynamic_member_sorted' => 'unknown',
        'walked_nested_other' => 'unknown',
        'popped_object' => 'unknown',
        'labels_by_key' => 'unknown',
        'words_by_local' => 'unknown',
        'post_written_loop' => 'unknown',
        'round_written_loop' => 'unknown',
        'copied_after_sort' => 'unknown',
        'concat_numbers' => 'unknown',
        // Known gap: a Collection the response never re-indexes sends the sorted list keyed, as an object.
        'collected_sorted' => 'string[]',
        'bitwise' => 'unknown',
        'shifted' => 'unknown',
        'kept_list' => 'string[]',
        'key' => 'string',
        'tmp' => 'string',
        'shuffled' => 'number[]',
    ]);

    // The fixture throws as a whole, so the list of strings preg_match() writes is checked on its own statement.
    $matched = [];
    preg_match('/a/', 'a', $matched);

    expect($matched)->toBe(['a']);
});

// PHP passes the callback the value and the key, so `...$rest` holds the list `[$key]`, which no element's type admits.
it('does not bind a variadic array_walk() parameter to one element', function () {
    $types = publishedResourceKeyTypes(VariadicWalkResource::class, Post::class);

    expect($types['listed'])->not->toBe('number[]')
        ->and($types['keyed'])->not->toBe('{ a: string }')
        ->and($types)->toBe(['listed' => 'unknown', 'keyed' => 'unknown'])
        ->and(new VariadicWalkResource(new Post)->resolve(Request::create('/')))
        ->toBe(['listed' => [[0], [1]], 'keyed' => ['a' => ['a']]]);
});

it('a top-level only() spread on another receiver holding one model flattens, and except() still does not', function () {
    expect(resourceKeyTypes(ReceiverOnlySpreadResource::class, Post::class))->toBe([
        'id' => 'number',
        'name' => 'string',
        'email' => 'string',
        'nested' => "Omit<Pick<User, 'id'>, 'x'> & { x: number }",
    ]);
});

it('a top-level only() spread flattens nothing on a receiver that holds no one concrete model', function (string $method, string $model) {
    $keys = [];

    foreach (resolve(AstEngine::class)->analyze(ReceiverOnlySpreadDeclinesResource::class, $method, $model)->properties as $property) {
        $keys[$property['name']] = $property['type'];
    }

    expect($keys)->toBe(['x' => 'number']);
})->with([
    'a nullsafe call' => ['nullsafe', Post::class],
    'a morphTo relation' => ['morphed', Image::class],
    'a to-many relation' => ['toMany', Post::class],
    'an abstract model' => ['abstractModel', Post::class],
]);

// Each own method's declaration is too vague to publish, so its returns type it, and never its model's namesake.
test('a resource method whose own declaration is vague publishes what its returns hold', function (string $key, string $type) {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(NamesakeInvoiceResource::class), NamesakeInvoice::class)->analyze()->properties)->keyBy('name');

    expect($props[$key]['type'])->toBe($type);
})->with([
    'a number the model\'s namesake formats as a string' => ['total', 'number'],
    'a delegation to the model\'s string namesake' => ['reference', 'string'],
    'the same method called statically' => ['static_total', 'number'],
    'the model\'s own namesake' => ['model_total', 'string'],
    'a vague array delegating to the model\'s shape' => ['summary', '{ a: number }'],
    'a string or a number' => ['branchy', 'string | number'],
]);

// A spread reads the helper's returns as the payload's own keys, the one literal arm's key optional.
test('a spread of a helper whose returns differ publishes the keys of each', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(NamesakeHelperSpreadResource::class), Post::class)->analyze()->properties);

    expect($props->mapWithKeys(fn (array $prop): array => [$prop['name'].($prop['optional'] ? '?' : '') => $prop['type']])->all())
        ->toBe(['id' => 'number', 'a' => 'number', 'b?' => 'string', 'slug' => 'string', 'active' => 'number']);
});

// A finder reads as a page reads it, the model it finds or null.
test('a helper read as a value publishes what its returns hold, and a finder inside whenHas() the model it finds', function (string $key, string $type) {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(NamesakeHelperBodyResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect(($props[$key]['optional'] ? '?' : '').$props[$key]['type'])->toBe($type);
})->with([
    'an untyped helper inside whenHas()' => ['helper_untyped', '?string'],
    'a first-class callable inside whenHas()' => ['fcc_method', '?string'],
    'an untyped helper' => ['shout_untyped', 'string'],
    'an untyped parameter, read as the string its call passes' => ['echoed_title', 'string'],
    'the same parameter, read as the number another call passes' => ['echoed_count', 'number'],
    'a list literal behind a vague array' => ['stages', 'string[]'],
    'a map() pipeline behind a vague array' => ['history', 'string[]'],
    'a pluck() behind a vague array' => ['ids', 'number[]'],
    'an untyped attribute read' => ['untyped_title', 'string'],
    'a variable returned after a closure\'s own return' => ['closure_first', '{ title: string; active: number }'],
    'a literal return beside a variable one' => ['mixed_meta', '{ a: number } | { a: number; b: string }'],
    'Str::upper(), whose conditional return is a string either way' => ['str_static', '?string'],
    'a finder' => ['find', '?User | null'],
    'keys() of the attribute whenHas() passes' => ['keys', '?string[]'],
]);

// A group that did not take part is dropped from the end of the matches, or kept as null under PREG_UNMATCHED_AS_NULL,
// and a named group keys the matches as an object; a pattern the call computes stays unread. A mark's MARK key replaces
// a group named MARK's on PHP 8.4 and is sent beside it on 8.5, so the JSON is compared as JSON.parse() reads it.
it('types preg_match()\'s matches from the pattern\'s groups and its flags', function () {
    AnalysisWarnings::reset();
    $post = fn (string $title): Post => (new Post)->forceFill(['title' => $title]);
    $sent = fn (string $title, array $query = []): string => (string) json_encode(sentAsJson(
        new PregMatchFlagsResource($post($title))->resolve(Request::create('/', 'GET', $query)),
    ));

    expect(publishedResourceKeyTypes(PregMatchFlagsResource::class, Post::class))->toBe([
        'plain' => 'string[]',
        'plain_direct' => 'string[]',
        'named' => '{ "0": string; first?: string; "1"?: string } | never[]',
        'named_direct' => '{ "0": string; first?: string; "1"?: string } | never[]',
        'named_first' => 'string | null',
        'first_matched' => 'string',
        'offset' => '[string, number][]',
        'unmatched' => '(string | null)[]',
        'named_unmatched' => '{ "0": string; first: string | null; "1": string | null; second: string | null; "2": string | null } | never[]',
        'named_offset' => '{ "0": [string, number]; first?: [string, number]; "1"?: [string, number] } | never[]',
        'zero_flags' => 'string[]',
        'all' => 'string[][]',
        'all_direct' => 'string[][]',
        'marked' => '{ "0": [string, number]; "1"?: [string, number]; MARK?: string } | never[]',
        'failing' => 'string[]',
        'mark_group' => '{ "0": string; MARK?: string; "1"?: string } | never[]',
        'mark_text' => 'string[]',
        'computed' => 'never[]',
    ])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The value on line 59 publishes `never[]`, an array that is always empty, because `$computed` could not be typed '
                .'and was left out of its union. Give what it reads a return type or a `@return` docblock.',
        ])
        ->and($sent('aBc'))->toBe('{"plain":["B","B"],"plain_direct":["B","B"],"named":{"0":"B","first":"B","1":"B"},'
            .'"named_direct":{"0":"B","first":"B","1":"B"},"named_first":"B","first_matched":"B","offset":[["B",1],["B",1]],'
            .'"unmatched":["B","B",null],"named_unmatched":{"0":"B","first":"B","1":"B","second":null,"2":null},'
            .'"named_offset":{"0":["B",1],"first":["B",1],"1":["B",1]},"zero_flags":["B","B"],"all":[["B"],["B"]],'
            .'"all_direct":[["B"],["B"]],"marked":{"0":["B",1],"1":["B",1],"MARK":"mk"},"failing":["B","B"],"mark_group":{"0":"B","MARK":"m","1":"B"},'
            .'"mark_text":["B","B"],"computed":[]}')
        ->and($sent('zzz', ['pattern' => 1]))->toBe('{"plain":[],"plain_direct":[],"named":[],"named_direct":[],"named_first":null,'
            .'"first_matched":"none","offset":[],"unmatched":[],"named_unmatched":[],"named_offset":[],"zero_flags":[],"all":[[],[]],'
            .'"all_direct":[[],[]],"marked":[],"failing":[],"mark_group":[],"mark_text":[],"computed":[]}');

    AnalysisWarnings::reset();
});

it('reads getAttribute() and getAttributeValue() of a literal key as the property read', function () {
    $author = new User;
    $author->forceFill(['id' => 3, 'name' => 'Ada']);
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'T', 'title_display' => 'T', 'status' => 0, 'user_id' => 3]);
    $post->setRelation('author', $author)->setRelation('comments', new EloquentCollection);
    $sent = sentAsJson(new AttributeReadsResource($post)->resolve(Request::create('/')));

    expect(resourceKeyTypes(AttributeReadsResource::class, Post::class))->toMatchArray([
        'attr' => 'string',
        'attr_value' => 'string',
        'attr_proxy' => 'string',
        'attr_local' => 'string',
        'attr_rel_one' => 'string',
        'attr_accessor' => 'string | null',
        'attr_rel_elem' => 'string | null',
        'attr_enum' => 'StatusType',
        'attr_relation' => 'User',
        'attr_closure?' => 'string',
        'attr_missing' => 'unknown',
        'attr_value_relation' => 'unknown',
    ])
        ->and($sent->attr)->toBe('T')
        ->and($sent->attr_relation->name)->toBe('Ada')
        ->and($sent->attr_value_relation)->toBeNull()
        ->and($sent->attr_rel_elem)->toBeNull()
        ->and($sent->attr_missing)->toBeNull();
});

it('reads a new model\'s column and to-one relation through getAttribute() as the null Laravel sends', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'T', 'title_display' => 'T', 'status' => 0]);
    $post->setRelation('author', new User)->setRelation('comments', new EloquentCollection);
    $sent = sentAsJson(new AttributeReadsResource($post)->resolve(Request::create('/')));

    expect(resourceKeyTypes(AttributeReadsResource::class, Post::class))->toMatchArray([
        'attr_new' => 'string | null',
        'attr_new_relation' => 'User | null',
        'prop_new_relation' => 'User | null',
    ])
        ->and([$sent->attr_new, $sent->attr_new_relation, $sent->prop_new_relation])->toBe([null, null, null]);
});

it('reads a new model\'s relation to one whose key a write set, or that has a default, without the null', function () {
    (new User)->forceFill(['id' => 1, 'name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x'])->save();
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'T', 'title_display' => 'T', 'status' => 0]);
    $post->setRelation('author', new User)->setRelation('comments', new EloquentCollection);
    $sent = sentAsJson(new AttributeReadsResource($post)->resolve(Request::create('/')));

    expect(resourceKeyTypes(AttributeReadsResource::class, Post::class))->toMatchArray([
        'filled_key_relation' => 'User',
        'filled_key_attr' => 'User',
        'default_relation' => 'User',
        'default_attr' => 'User',
    ])
        ->and([$sent->filled_key_relation->name, $sent->filled_key_attr->name])->toBe(['Ada', 'Ada'])
        ->and($sent->default_relation)->not->toBeNull()
        ->and($sent->default_attr)->not->toBeNull();
});

it('keeps today\'s reading for a getAttribute() key that is no literal, an unpacked one and the original-value reads', function () {
    expect(resourceKeyTypes(AttributeReadsResource::class, Post::class))->toMatchArray([
        'attr_dynamic' => 'unknown',
        'attr_unpacked' => 'unknown',
        'raw_original' => 'unknown',
        'original' => 'unknown',
    ]);
});

/**
 * The memo's keys that match $pattern, by the name its first group captures, each with whether it was read with the
 * gap mode on (`gaps`), off (`plain`) or both, in the order the reads stored them.
 *
 * @return array<string, string>
 */
function gapModeReads(string $pattern): array
{
    $reads = [];

    foreach (resolve(AnalysisMemo::class)->keys() as $key) {
        if (preg_match($pattern, $key, $match) === 1) {
            $mode = str_ends_with($key, '@gaps') ? 'gaps' : 'plain';
            $reads[$match[1]] = array_values(array_unique([...$reads[$match[1]] ?? [], $mode]));
        }
    }

    return array_map(static fn (array $modes): string => implode(', ', $modes), $reads);
}

/**
 * The helper methods a run read through MethodReturnTypeResolver, each with the gap mode it read them in.
 *
 * @return array<string, string>
 */
function gapModeHelperReads(): array
{
    return gapModeReads('/^method-return:[^@]+@(\w+)/');
}

it('reads a key its @return types in the gap mode, and neither a vague key nor one it leaves out', function () {
    new ResourceAstAnalyzer(new ReflectionClass(GapModeKeysResource::class))->analyze();

    expect(gapModeHelperReads())->toBe(['typedRead' => 'gaps', 'vagueRead' => 'plain', 'untypedRead' => 'plain']);
})->group('gap-mode');

it('reads the keys a record types as its @return spells them', function (string $method, array $reads) {
    new ResourceAstAnalyzer(new ReflectionClass(GapModeKeysResource::class), methodName: $method)->analyze();

    expect(gapModeHelperReads())->toBe($reads);
})->with([
    'an informative record, an index signature aside' => ['typedRecord', ['recordRead' => 'gaps', 'signatureRead' => 'plain']],
    'a record of mixed' => ['mixedRecord', ['mixedRead' => 'plain']],
    'an optional member and an int member' => ['spelledKeys', ['rowsRead' => 'gaps', 'zeroRead' => 'gaps']],
])->group('gap-mode');

it('reads no key of share() or provide() in the gap mode for their own @return, but a spread helper\'s own typed key', function (string $subject, string $method, string $own) {
    new ResourceAstAnalyzer(new ReflectionClass($subject), methodName: $method)->analyze();

    expect(gapModeHelperReads())->toBe([$own => 'plain', 'partRead' => 'gaps', 'looseRead' => 'plain']);
})->with([
    'share()' => [GapModeShareMiddleware::class, 'share', 'sharedRead'],
    'provide()' => [GapModeMetadataProvider::class, 'provide', 'providedRead'],
])->group('gap-mode');

it('reads in the gap mode what a level read brings beside a key its @return types', function (string $method, string $helper) {
    new ResourceAstAnalyzer(new ReflectionClass(GapModeLevelsResource::class), methodName: $method)->analyze();

    expect(gapModeHelperReads())->toBe([$helper => 'gaps']);
})->with([
    'a spread helper' => ['spreadsHelper', 'spreadRead'],
    'a whole return of a helper' => ['returnsHelper', 'returnedRead'],
    'a returned local\'s whole write' => ['writesLocal', 'writtenRead'],
    'the walk\'s alias' => ['aliasesWalk', 'aliasRead'],
    'the walk\'s alias in a += of the variable' => ['addsAliasedKey', 'addedAliasRead'],
    'the walk\'s alias in a whole write spreading the variable' => ['spreadsAliasedKey', 'spreadAliasRead'],
    'a merge() call' => ['mergesLiteral', 'mergedRead'],
    'a merge() literal\'s typed key' => ['mergesTypedKey', 'mergedTypedRead'],
    'an eagerly bound helper argument' => ['passesArgument', 'argumentRead'],
    'a documented helper\'s argument under an undocumented caller' => ['passesDocumentedArgument', 'documentedArgumentRead'],
    'a value spread the fold writes in place' => ['spreadsValue', 'pairs'],
    'a map spread' => ['spreadsMap', 'counts'],
])->group('gap-mode');

it('reads with the gap mode off what a level read brings where no @return types a key', function (string $method, string $helper) {
    new ResourceAstAnalyzer(new ReflectionClass(GapModeLevelsResource::class), methodName: $method)->analyze();

    expect(gapModeHelperReads())->toBe([$helper => 'plain']);
})->with([
    'an untyped key the walk writes beside a typed key that never reads the variable' => ['writesBesideKey', 'besideRead'],
    'an index signature the walk writes from the variable' => ['writesSignatureAlias', 'signatureAliasRead'],
    'an undocumented helper\'s argument under an undocumented caller' => ['passesPlainArgument', 'plainArgumentRead'],
])->group('gap-mode');

it('reads a whole return of parent::toArray() in the gap mode beside a key its @return types', function () {
    new ResourceAstAnalyzer(new ReflectionClass(GapModeChildResource::class))->analyze();

    expect(gapModeHelperReads())->toBe(['parentRead' => 'gaps']);
})->group('gap-mode');

it('reads a merge() closure\'s default in the gap mode beside a key its @return types', function () {
    $analyzer = new class(new ReflectionClass(GapModeLevelsResource::class), null, 'mergesClosureDefault') extends ResourceAstAnalyzer
    {
        /**
         * The subject's handlers behind one that remembers each `new` it sees, so its key says the read's gap mode.
         *
         * @return list<ExpressionHandler>
         */
        protected function handlers(): array
        {
            $probe = new class implements ExpressionHandler
            {
                /** @return list<class-string<Expr>> */
                public function nodeClasses(): array
                {
                    return [New_::class];
                }

                /** Remember the class each `new` names, typing nothing. */
                public function resolve(Expr $expr, AnalysisScope $scope, ExpressionEngine $engine): ?array
                {
                    if ($expr instanceof New_ && $expr->class instanceof Name) {
                        resolve(AnalysisMemo::class)->remember('probe-new:'.$expr->class->toString(), static fn (): null => null);
                    }

                    return null;
                }
            };

            return [$probe, ...parent::handlers()];
        }
    };

    $analyzer->analyze();

    expect(gapModeReads('/^probe-new:(.+?)(?:@|$)/'))->toBe([GapModeHeldValue::class => 'gaps']);
})->group('gap-mode');

it('reads a model accessor under a typed key in the gap mode, and a caster body with it off', function () {
    new ResourceAstAnalyzer(new ReflectionClass(GapModeModelReadsResource::class), GapModeReadsPost::class)->analyze();

    expect(gapModeReads('/^accessor-body:[^@]+@(\w+)/'))->toBe(['summary' => 'gaps'])
        ->and(gapModeHelperReads())->toBe(['summaryText' => 'gaps', 'label' => 'plain'])
        ->and(gapModeReads('/^caster-body:([^@]+)@/'))->toBe([GapModeLabelCast::class => 'plain']);
})->group('gap-mode');

it('keeps a gap in the gap mode for a spread helper\'s return that leaves a key untyped with no write to name (PJ3b)', function (bool $shows) {
    $analyzer = new class(new ReflectionClass(GapModeKeysResource::class)) extends ResourceAstAnalyzer
    {
        /**
         * The helper join of two returns, the second leaving `k` untyped.
         */
        public function joinedReturns(): string
        {
            [$typed, $untyped] = [new ResourceAnalysis, new ResourceAnalysis];
            $typed->addProperty('k', ['type' => 'string', 'optional' => false]);
            $untyped->addProperty('k', ['type' => 'unknown', 'optional' => false]);
            $returns = [new Variable('typed'), new Variable('untyped')];

            return $this->recordedMergeJoin(
                $this->mergeReturnBranches([$typed, $untyped], dropsUntypedBranches: true, returns: $returns, scope: $this->analysisScope()),
                [$typed, $untyped],
                $returns,
            )->properties[0]['type'];
        }
    };
    $type = $shows ? resolve(AnalysisMemo::class)->showingGaps($analyzer->joinedReturns(...)) : $analyzer->joinedReturns();

    expect(VisibleGaps::stripped($type)[0])->toBe('string')
        ->and(VisibleGaps::ids($type))->toHaveCount($shows ? 1 : 0);
})->with([false, true]);

it('strips the gaps its @return leaves only in a frame entered with the gap mode off, so a caller can fill them', function () {
    $analyze = fn (): string => new ResourceAstAnalyzer(new ReflectionClass(GapFillParentResource::class))->analyze()->properties[0]['type'];
    $shown = resolve(AnalysisMemo::class)->showingGaps($analyze);

    expect($analyze())->toBe('null[]')
        ->and(VisibleGaps::ids($shown))->toHaveCount(1)
        ->and(VisibleGaps::stripped($shown)[0])->toBe('null[]');
});

it('strips a key its @return leaves untyped before the frame joins its returns, and keeps a typed key\'s gaps for the merge', function () {
    $analyzer = new class(new ReflectionClass(GapFillBranchesResource::class)) extends ResourceAstAnalyzer
    {
        /** @var list<array<string, string>> each branch's keys as the join reads them, `gaps` where one holds a gap */
        public array $joined = [];

        /**
         * Record each branch's keys, then join the branches as the analyzer does.
         *
         * @param  list<ResourceAnalysis>  $analyses
         * @param  list<Node>  $returns
         */
        public function mergeReturnBranches(
            array $analyses,
            bool $dropsUntypedBranches = false,
            bool $keepsLoneNull = false,
            array $returns = [],
            ?AnalysisScope $scope = null,
            ?Closure $dropsArmsAt = null,
        ): ResourceAnalysis {
            foreach ($analyses as $branch) {
                $this->joined[] = array_map(
                    fn (string $type): string => VisibleGaps::ids($type) === [] ? 'plain' : 'gaps',
                    array_column($branch->properties, 'type', 'name'),
                );
            }

            return parent::mergeReturnBranches($analyses, $dropsUntypedBranches, $keepsLoneNull, $returns, $scope, $dropsArmsAt);
        }
    };

    expect(array_column($analyzer->analyze()->properties, 'type', 'name'))->toBe(['k' => 'string | number[]', 'loose' => 'string'])
        ->and($analyzer->joined)->toBe([['k' => 'gaps', 'loose' => 'plain'], ['k' => 'plain', 'loose' => 'plain']]);
})->group('gap-mode');

// ─────────────────────────────────────────────────────────────────────────────
// EnumResource wraps spelled where they are read (GH-160): each arm publishes as it does alone
// ─────────────────────────────────────────────────────────────────────────────

describe('an EnumResource wrap spells its AsEnum type wherever it is read (GH-160)', function () {
    test('publishes each probe key as its arms publish alone, in arm order', function (string $resource, array $keys) {
        expect(resourceProps($resource))->toMatchArray($keys);
    })->with([
        'two or three wraps under a key, in a list and nested' => [NestedWrapsResource::class, [
            'under_key' => '{ subject: AsEnum<typeof Status> | AsEnum<typeof Role> }',
            'in_list' => '(AsEnum<typeof Status> | AsEnum<typeof Role>)[]',
            'two_levels' => '{ outer: { inner: AsEnum<typeof Status> | AsEnum<typeof Role> } }',
            'three_under_key' => '{ subject: AsEnum<typeof Status> | AsEnum<typeof Role> | AsEnum<typeof Visibility> }',
            'three_top' => 'AsEnum<typeof Role> | AsEnum<typeof Status> | AsEnum<typeof Visibility>',
            'three_wraps_two_enums' => 'AsEnum<typeof Status> | AsEnum<typeof Priority> | null',
            'when_two_wraps_one_nullable' => 'AsEnum<typeof Status> | AsEnum<typeof MediaType> | null',
            'wrap_or_object_wrap' => 'AsEnum<typeof Status> | { inner: AsEnum<typeof Visibility> }',
            'when_wrap_or_object_wrap' => 'AsEnum<typeof Status> | { inner: AsEnum<typeof Visibility> }',
        ]],
        'a wrap beside a read, a case, a literal or a list of its enum' => [WrapBesideReadResource::class, [
            'wrap_or_nested_value' => 'AsEnum<typeof MediaType> | MediaTypeType | string',
            'wrap_or_nested_nullable_value' => 'AsEnum<typeof MediaType> | MediaTypeType | null',
            'match_wrap_read_literal' => 'AsEnum<typeof Status> | StatusType | string',
            'match_wrap_value_name' => 'AsEnum<typeof Status> | StatusType | StatusKind',
            'match_wrap_value_other' => 'AsEnum<typeof Status> | StatusType | string',
            'nested_make_or_collection_or_read' => 'AsEnum<typeof Status> | AsEnum<typeof Status>[] | StatusType',
            'collection_or_plain_list' => 'AsEnum<typeof Status>[] | StatusType[]',
            'wrap_or_other_enum_case' => 'AsEnum<typeof Role> | StatusType',
            'wrap_or_nested_nullable_case' => 'AsEnum<typeof Status> | StatusType | null',
            'wrap_or_object_value' => 'AsEnum<typeof MediaType> | { v: MediaTypeType }',
        ]],
        'wraps of the app\'s and the CRM\'s Status' => [SameNamedWrapsResource::class, [
            'app_or_crm_wrap' => 'AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus>',
            'app_or_crm_wrap_when' => 'AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus>',
            'app_or_crm_wrap_under_key' => '{ subject: AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus> }',
            'wrap_or_two_reads' => 'AsEnum<typeof WorkbenchStatus> | WorkbenchStatusType | CrmStatusType',
            'crm_spread_over_wrap' => '{ c: AsEnum<typeof WorkbenchStatus> | CrmStatusType }',
            'literals_nested_crm' => '{ s: WorkbenchStatusType; x: { c: CrmStatusType } } | { s: WorkbenchStatusType; x: null }',
            'app_or_crm_wrap_or_read' => 'AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus> | WorkbenchStatusType',
        ]],
        'branches writing wraps or reads of the app\'s or the CRM\'s Status' => [BranchedSameNamedWrapsResource::class, [
            'written' => 'AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus>',
            'read' => 'WorkbenchStatusType | CrmStatusType',
            'nested' => '{ w: AsEnum<typeof WorkbenchStatus> } | { w: AsEnum<typeof CrmStatus> }',
        ]],
        'returns of wraps or reads of the app\'s or the CRM\'s Status, the app\'s twice' => [SameNamedWrapReturnsResource::class, [
            'wrap' => 'AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus>',
            'read' => 'WorkbenchStatusType | CrmStatusType',
        ]],
        'keyed map() bodies of the app\'s and the CRM\'s Status' => [KeyedSameNamedMapsResource::class, [
            'wraps' => '(AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus>)[] | Record<string, (AsEnum<typeof WorkbenchStatus> | AsEnum<typeof CrmStatus>)>',
            'reads' => '(WorkbenchStatusType | CrmStatusType)[] | Record<string, (WorkbenchStatusType | CrmStatusType)>',
            'objects' => '{ app: WorkbenchStatusType; crm: CrmStatusType }[] | Record<string, { app: WorkbenchStatusType; crm: CrmStatusType }>',
        ]],
        'rows, or null, before wraps' => [RowsBesideWrapsResource::class, [
            'rows_then_two_wraps' => '{ c: CrmStatusType; s: WorkbenchStatusType }[] | AsEnum<typeof WorkbenchStatus> | AsEnum<typeof Role>',
            'rows_then_three_wraps' => '{ c: CrmStatusType; s: WorkbenchStatusType }[] | AsEnum<typeof WorkbenchStatus> | AsEnum<typeof Role> | AsEnum<typeof Visibility>',
            'named_rows_then_two_wraps' => '{ n: string }[] | AsEnum<typeof WorkbenchStatus> | AsEnum<typeof Role>',
            'null_then_two_wraps' => 'AsEnum<typeof WorkbenchStatus> | AsEnum<typeof Role> | null',
        ]],
        'a wrap, a bare read and rows the @return fills' => [DeclaredWrapRowsResource::class, [
            'subject' => 'AsEnum<typeof Status> | StatusType | { s: StatusType }[]',
        ]],
        'a helper returning a ternary of two wraps' => [WrapHelpersResource::class, [
            'picked' => 'AsEnum<typeof Status> | AsEnum<typeof Visibility> | null',
            'status_wrap?' => 'AsEnum<typeof Status>',
        ]],
        'a walked wrap beside a read of another enum' => [WalkedWrapResource::class, [
            'state' => 'AsEnum<typeof Status> | VisibilityType | null',
        ]],
    ]);

    // An untyped helper's shape names its enum by its alias, so a key read off it keeps the class behind the token.
    test('reads a key off an untyped helper\'s array as its member, beside a wrap or alone', function () {
        $beside = new ResourceTransformer(WrapBesideReadResource::class)->data();
        $alone = new ResourceTransformer(HelperOffsetReadsResource::class)->data();

        expect($beside->properties['wrap_or_helper_offset']['type'])->toBe('AsEnum<typeof MediaType> | MediaTypeType')
            ->and($beside->typeImports['../../../enums'])->toContain('MediaTypeType')
            ->and(array_map(fn (array $property): string => $property['type'], $alone->properties))->toBe([
                'kind' => 'MediaTypeType',
                'crm' => 'CrmStatusType',
                'picked' => 'WorkbenchStatusType | CrmStatusType',
            ])
            ->and($alone->typeImports)->toBe([
                '../../../../../../workbench/app/enums' => ['MediaTypeType', 'StatusType as WorkbenchStatusType'],
                '../../../../../../workbench/crm/enums' => ['StatusType as CrmStatusType'],
            ]);
    });

    // The app enum's wrap in two arms is one object, its const read by class beside the CRM enum's.
    test('keeps a literal repeating a wrap apart from one wrapping a same-named enum, each const imported once', function () {
        $data = new ResourceTransformer(RepeatedArmWrapsResource::class)->data();

        expect($data->properties['repeated']['type'])
            ->toBe('{ e: AsEnum<typeof WorkbenchStatus>; x: number } | { e: AsEnum<typeof CrmStatus>; x: string }')
            ->and($data->valueImports)->toBe([
                '../../../../../../workbench/app/enums' => ['Status as WorkbenchStatus'],
                '../../../../../../workbench/crm/enums' => ['Status as CrmStatus'],
            ])
            ->and($data->typeImports)->toBe([]);
    });

    // The inner wrap of an object arm names its own const beside a same-named one an outer arm wraps.
    test('names the CRM const a wrap inside an object arm holds, beside the app wrap of the other arm', function () {
        $data = new ResourceTransformer(WarehouseWrapOrObjectWrapResource::class)->data();
        $either = 'AsEnum<typeof WorkbenchStatus> | { inner: AsEnum<typeof CrmStatus> | null } | null';

        expect(array_map(fn (array $property): string => $property['type'], $data->properties))
            ->toBe(['ternary' => $either, 'when' => $either])
            ->and($data->valueImports)->toBe([
                '../../../../../../workbench/app/enums' => ['Status as WorkbenchStatus'],
                '../../../../../../workbench/crm/enums' => ['Status as CrmStatus'],
            ]);
    });

    // Laravel drops the key with a collection over a missing payload, so a helper returning one publishes it optional.
    test('publishes optional a helper\'s collection of wraps over a when*() payload', function () {
        expect(resourceProps(CollectionOfWhenPayloadHelpersResource::class))->toBe([
            'week_days?' => 'AsEnum<typeof WeekDays>[] | null',
            'active_days?' => 'AsEnum<typeof WeekDays>[] | null',
        ]);
    });

    // Without the tolki package a wrap prints its enum's value type, read by class like any token of that type.
    test('reads each wrap by class without the tolki package', function (string $resource, array $keys) {
        config()->set('ts-publish.enums.use_tolki_package', false);

        expect(resourceProps($resource))->toMatchArray($keys);
    })->with([
        'rows before wraps' => [RowsBesideWrapsResource::class, [
            'rows_then_two_wraps' => '{ c: CrmStatusType; s: WorkbenchStatusType }[] | WorkbenchStatusType | RoleType',
            'rows_then_three_wraps' => '{ c: CrmStatusType; s: WorkbenchStatusType }[] | WorkbenchStatusType | RoleType | VisibilityType',
        ]],
        'wraps of the app\'s and the CRM\'s Status' => [SameNamedWrapsResource::class, [
            'app_or_crm_wrap' => 'WorkbenchStatusType | CrmStatusType',
            'app_or_crm_wrap_when' => 'WorkbenchStatusType | CrmStatusType',
            'app_or_crm_wrap_under_key' => '{ subject: WorkbenchStatusType | CrmStatusType }',
            'wrap_or_two_reads' => 'WorkbenchStatusType | CrmStatusType',
            'crm_spread_over_wrap' => '{ c: WorkbenchStatusType | CrmStatusType }',
            'literals_nested_crm' => '{ s: WorkbenchStatusType; x: { c: CrmStatusType } } | { s: WorkbenchStatusType; x: null }',
            'app_or_crm_wrap_or_read' => 'WorkbenchStatusType | CrmStatusType',
        ]],
        'branches writing wraps or reads of the app\'s or the CRM\'s Status' => [BranchedSameNamedWrapsResource::class, [
            'written' => 'WorkbenchStatusType | CrmStatusType',
            'read' => 'WorkbenchStatusType | CrmStatusType',
            'nested' => '{ w: WorkbenchStatusType } | { w: CrmStatusType }',
        ]],
        'returns of wraps or reads of the app\'s or the CRM\'s Status, the app\'s twice' => [SameNamedWrapReturnsResource::class, [
            'wrap' => 'WorkbenchStatusType | CrmStatusType',
            'read' => 'WorkbenchStatusType | CrmStatusType',
        ]],
        'keyed map() bodies of the app\'s and the CRM\'s Status' => [KeyedSameNamedMapsResource::class, [
            'wraps' => '(WorkbenchStatusType | CrmStatusType)[] | Record<string, (WorkbenchStatusType | CrmStatusType)>',
            'reads' => '(WorkbenchStatusType | CrmStatusType)[] | Record<string, (WorkbenchStatusType | CrmStatusType)>',
            'objects' => '{ app: WorkbenchStatusType; crm: CrmStatusType }[] | Record<string, { app: WorkbenchStatusType; crm: CrmStatusType }>',
        ]],
    ]);
});

// GH-76: a method's returns and a returned variable's branches keep a model and a resource of one name apart, and two
// models of one name, each under its own alias.
test('keeps two classes of one name apart through a method\'s returns and a returned variable\'s branches', function () {
    $returns = new ResourceTransformer(AddressKindsReturnsResource::class)->data();
    $overwrite = new ResourceTransformer(AddressKindsOverwriteResource::class)->data();

    expect(array_map(fn (array $property): string => $property['type'], $returns->properties))->toBe([
        'address' => 'WorkbenchAddress | WorkbenchAddress2 | null',
        'user' => 'WorkbenchUser | CrmUser | null',
    ])->and($returns->typeImports)->toBe([
        '../../../../../../workbench/app/http/resources' => ['Address as WorkbenchAddress'],
        '../../../../../../workbench/app/models' => ['Address as WorkbenchAddress2', 'User as WorkbenchUser'],
        '../../../../../../workbench/crm/models' => ['User as CrmUser'],
    ])->and(array_map(fn (array $property): string => $property['type'], $overwrite->properties))->toBe([
        'data' => '{ resource: WorkbenchAddress | WorkbenchAddress2 | null; model: WorkbenchAddress2 | null; user: WorkbenchUser | CrmUser | null }',
        'resource' => 'WorkbenchAddress | WorkbenchAddress2 | null',
        'model' => 'WorkbenchAddress2 | null',
        'user' => 'WorkbenchUser | CrmUser | null',
    ])->and($overwrite->typeImports)->toBe($returns->typeImports);
});

// The join leaves out the return it cannot type, keeps two classes of one name apart, and warns.
test('leaves an untyped return out beside two classes of one name, and warns naming each value', function () {
    AnalysisWarnings::reset();

    expect(resourceProps(UntypedReturnBesideSameNamedResource::class))->toBe([
        'status' => 'WorkbenchStatusType | CrmStatusType',
        'user' => 'WorkbenchUser | CrmUser | null',
    ])->and(array_column(AnalysisWarnings::all(), 'message'))->toBe(array_map(
        fn (string $value): string => "The value on line 29 leaves out `{$value}`, which could not be typed, so its "
            .'published type may not admit every value it sends. Give what it reads a return type or a `@return` docblock.',
        ["json_decode((string) \$request->input('x'))", "json_decode((string) \$request->input('y'))"],
    ));
});

// GH-76: array_filter() and a keyed collection's all() spell each row twice, so the object arm keeps each row's
// classes.
test('keeps two same-named enums apart in the object arm a filtered list or a keyed all() adds', function () {
    expect(analyzedKeyTypes(FilteredSameNamedRows::class, 'payload'))->toBe([
        'filtered' => '{ app: WorkbenchStatusType; crm: CrmStatusType }[] | Record<number, { app: WorkbenchStatusType; crm: CrmStatusType }>',
        'keyed' => '{ app: WorkbenchStatusType; crm: CrmStatusType }[] | Record<string, { app: WorkbenchStatusType; crm: CrmStatusType }>',
    ]);
});

// GH-76: a resource re-indexes a filtered list's Record arm into its list arm, and each token after it keeps its class.
test('keeps each class of one name apart past a filtered list the resource re-indexes', function (bool $tolki, array $types, array $values) {
    config()->set('ts-publish.enums.use_tolki_package', $tolki);
    $data = new ResourceTransformer(FilteredSameNamedListsResource::class)->data();

    expect(array_map(fn (array $property): string => $property['type'], $data->properties))->toBe($types)
        ->and(analyzedKeyTypes(FilteredSameNamedListsResource::class))->toBe($types)
        ->and($data->typeImports)->toBe([
            '../../../../crm/enums' => ['StatusType as CrmStatusType'],
            '../../../enums' => ['StatusType as WorkbenchStatusType'],
            '../../../models' => ['Address as WorkbenchAddress2'],
            '..' => ['Address as WorkbenchAddress'],
        ])
        ->and($data->valueImports)->toBe($values);
})->with([
    'with the tolki package' => [true, [
        'either' => '(CrmStatusType | WorkbenchStatusType)[] | WorkbenchStatusType[]',
        'app_after' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'crm_after' => '{ list: (WorkbenchStatusType | CrmStatusType)[]; one: CrmStatusType }',
        'model_after' => '{ list: (WorkbenchAddress | WorkbenchAddress2)[]; one: WorkbenchAddress2 | null }',
        'wrap_after' => '{ list: (AsEnum<typeof CrmStatus> | AsEnum<typeof WorkbenchStatus>)[]; one: AsEnum<typeof WorkbenchStatus> }',
        'reads' => '(CrmStatusType | WorkbenchStatusType)[] | WorkbenchStatusType[]',
        'wraps' => '(AsEnum<typeof CrmStatus> | AsEnum<typeof WorkbenchStatus>)[] | AsEnum<typeof WorkbenchStatus>[]',
        'addresses' => '(WorkbenchAddress | WorkbenchAddress2)[] | (WorkbenchAddress2 | null)[]',
        'mixed' => '(WorkbenchAddress | AsEnum<typeof CrmStatus> | WorkbenchAddress2 | AsEnum<typeof WorkbenchStatus>)[] | AsEnum<typeof WorkbenchStatus>[]',
    ], [
        '../../../../crm/enums' => ['Status as CrmStatus'],
        '../../../enums' => ['Status as WorkbenchStatus'],
    ]],
    'without the tolki package' => [false, [
        'either' => '(CrmStatusType | WorkbenchStatusType)[] | WorkbenchStatusType[]',
        'app_after' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'crm_after' => '{ list: (WorkbenchStatusType | CrmStatusType)[]; one: CrmStatusType }',
        'model_after' => '{ list: (WorkbenchAddress | WorkbenchAddress2)[]; one: WorkbenchAddress2 | null }',
        'wrap_after' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'reads' => '(CrmStatusType | WorkbenchStatusType)[] | WorkbenchStatusType[]',
        'wraps' => '(CrmStatusType | WorkbenchStatusType)[] | WorkbenchStatusType[]',
        'addresses' => '(WorkbenchAddress | WorkbenchAddress2)[] | (WorkbenchAddress2 | null)[]',
        'mixed' => '(WorkbenchAddress | CrmStatusType | WorkbenchAddress2 | WorkbenchStatusType)[] | WorkbenchStatusType[]',
    ], []],
]);

// GH-76: a `@return` slotting an override spelled like a class keeps each slot on its token through the re-index.
test('keeps a declared slot on its token past a filtered list the resource re-indexes', function (string $resource, bool $tolki, array $lines) {
    config()->set('ts-publish.enums.use_tolki_package', $tolki);
    config()->set('ts-publish.output_to_files', false);

    $content = new ResourceWriter(new Filesystem)->write(new ResourceTransformer($resource));

    expect(array_values(preg_grep('/^(import |    pair: )/', explode("\n", $content)) ?: []))->toBe($lines);
})->with([
    'two Status enums, with the tolki package' => [DeclaredOverrideFilteredStatusesResource::class, true, [
        "import type { User } from '@js/types/ui';",
        "import type { StatusType as WorkbenchStatusType } from '../../../../../../workbench/app/enums';",
        "import type { User as WorkbenchUser } from '../../../../../../workbench/app/models';",
        "import type { StatusType as CrmStatusType } from '../../../../../../workbench/crm/enums';",
        '    pair: { list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType; a: WorkbenchUser; b: User };',
    ]],
    'two Status enums, without the tolki package' => [DeclaredOverrideFilteredStatusesResource::class, false, [
        "import type { User } from '@js/types/ui';",
        "import type { StatusType as WorkbenchStatusType } from '../../../../../../workbench/app/enums';",
        "import type { User as WorkbenchUser } from '../../../../../../workbench/app/models';",
        "import type { StatusType as CrmStatusType } from '../../../../../../workbench/crm/enums';",
        '    pair: { list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType; a: WorkbenchUser; b: User };',
    ]],
    'two User models, with the tolki package' => [DeclaredOverrideFilteredUsersResource::class, true, [
        "import type { User } from '@js/types/ui';",
        "import type { User as WorkbenchUser } from '../../../../../../workbench/app/models';",
        "import type { User as CrmUser } from '../../../../../../workbench/crm/models';",
        '    pair: { list: (CrmUser | WorkbenchUser)[]; a: WorkbenchUser; b: User };',
    ]],
    'two User models, without the tolki package' => [DeclaredOverrideFilteredUsersResource::class, false, [
        "import type { User } from '@js/types/ui';",
        "import type { User as WorkbenchUser } from '../../../../../../workbench/app/models';",
        "import type { User as CrmUser } from '../../../../../../workbench/crm/models';",
        '    pair: { list: (CrmUser | WorkbenchUser)[]; a: WorkbenchUser; b: User };',
    ]],
]);

// GH-76: array_values(), values() and an array cast merge a list's arms, and keep each token after them on its class.
test('keeps each class of one name apart past the values of a filtered or keyed list', function (bool $tolki, array $types) {
    config()->set('ts-publish.enums.use_tolki_package', $tolki);

    expect(analyzedKeyTypes(ValuesOfSameNamedLists::class, 'payload'))->toBe($types);
})->with([
    'with the tolki package' => [true, [
        'values' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'one_class' => '{ list: WorkbenchStatusType[]; one: CrmStatusType }',
        'of_all' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'of_key_by' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'collection_values' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'wraps' => '{ list: (AsEnum<typeof CrmStatus> | AsEnum<typeof WorkbenchStatus>)[]; one: AsEnum<typeof WorkbenchStatus> }',
        'models' => '{ list: (WorkbenchAddress | WorkbenchAddress2)[]; one: WorkbenchAddress2 | null }',
        'either_values' => 'CrmStatusType[] | WorkbenchStatusType[]',
        'either_cast' => 'Record<string, CrmStatusType> | Record<string, WorkbenchStatusType>',
    ]],
    'without the tolki package' => [false, [
        'values' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'one_class' => '{ list: WorkbenchStatusType[]; one: CrmStatusType }',
        'of_all' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'of_key_by' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'collection_values' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'wraps' => '{ list: (CrmStatusType | WorkbenchStatusType)[]; one: WorkbenchStatusType }',
        'models' => '{ list: (WorkbenchAddress | WorkbenchAddress2)[]; one: WorkbenchAddress2 | null }',
        'either_values' => 'CrmStatusType[] | WorkbenchStatusType[]',
        'either_cast' => 'Record<string, CrmStatusType> | Record<string, WorkbenchStatusType>',
    ]],
]);

// A declared shape names the class behind each of its enum tokens, so alternating same-named enums keep theirs.
test('reads a helper\'s declared shape alternating two same-named enums token by token', function () {
    $data = new ResourceTransformer(DeclaredSameNamedEnumsResource::class)->data();

    expect(array_map(fn (array $property): string => $property['type'], $data->properties))->toBe([
        'shape' => '{ a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType | null }',
        'nested' => '{ x: { a: CrmStatusType; b: WorkbenchStatusType }; c: CrmStatusType }',
        'rows' => '{ a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType }[]',
        'nullable' => '{ a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType } | null',
        'either' => 'CrmStatusType | { a: WorkbenchStatusType; b: CrmStatusType }',
        'listed' => '{ rows: { a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType }[]; d: CrmStatusType }',
    ])->and($data->typeImports)->toBe([
        '../../../../../../workbench/app/enums' => ['StatusType as WorkbenchStatusType'],
        '../../../../../../workbench/crm/enums' => ['StatusType as CrmStatusType'],
    ]);
});

// A key the resource's own only() or except() keeps names each class behind its tokens, two same-named enums' too.
test('publishes each class of an attribute the resource\'s own only() or except() keeps, token by token', function (string $resource, array $types, array $imports) {
    $data = new ResourceTransformer($resource)->data();

    expect(array_intersect_key(array_map(fn (array $property): string => $property['type'], $data->properties), $types))
        ->toBe($types)
        ->and($data->typeImports)->toBe($imports);
})->with([
    'two enums, and two models that share a name' => [
        OnlyTwoClassAccessorsResource::class,
        [
            'id' => 'number',
            'last_user_activity_by_typed' => 'CrmUser | WorkbenchUser | null',
            'review_priority' => 'StatusType | PriorityType | null',
        ],
        [
            '../../../../../../workbench/app/enums' => ['PriorityType', 'StatusType'],
            '../../../../../../workbench/app/models' => ['User as WorkbenchUser'],
            '../../../../../../workbench/crm/models' => ['User as CrmUser'],
        ],
    ],
    'two enums that share a name' => [
        OnlyTwoStatusPostResource::class,
        [
            'either_status' => 'WorkbenchStatusType | CrmStatusType',
            'alternating_statuses' => '{ a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType }',
        ],
        [
            '../../../../../../workbench/app/enums' => ['StatusType as WorkbenchStatusType'],
            '../../../../../../workbench/crm/enums' => ['StatusType as CrmStatusType'],
        ],
    ],
    'two enums that share a name, through except()' => [
        ExceptTwoStatusPostResource::class,
        [
            'status_or_lead' => 'WorkbenchStatusType | CrmStatusType | null',
            'either_status' => 'WorkbenchStatusType | CrmStatusType',
            'alternating_statuses' => '{ a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType }',
        ],
        [
            '../../../../../../workbench/app/enums' => ['StatusType as WorkbenchStatusType'],
            '../../../../../../workbench/crm/enums' => ['StatusType as CrmStatusType'],
            '../../../../../../workbench/crm/models' => ['User'],
        ],
    ],
]);

// A merge call's value and default join by class, so a key either sends keeps both same-named models.
test('publishes both same-named models a mergeWhen() writes under one key, each under its own alias', function () {
    $data = new ResourceTransformer(MergeWhenSameNamedUsersResource::class)->data();

    expect($data->properties['party']['type'])->toBe('CrmUser | WorkbenchUser')
        ->and($data->typeImports)->toBe([
            '../../../../../../workbench/app/models' => ['User as WorkbenchUser'],
            '../../../../../../workbench/crm/models' => ['User as CrmUser'],
        ]);
});

test('reads a model getter alternating two same-named enums token by token, at the top level and a level down', function () {
    expect(array_map(fn (array $property): string => $property['type'], new ResourceTransformer(TwoStatusPostResource::class)->data()->properties))->toBe([
        'alternating' => '{ a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType }',
        'declared' => '{ a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType | null }',
        'nested' => '{ x: { a: WorkbenchStatusType; b: CrmStatusType; c: WorkbenchStatusType | null } }',
    ]);
});
