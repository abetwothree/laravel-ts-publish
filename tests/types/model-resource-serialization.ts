import type { SerializedChildPostResource, SerializedPostResource } from '../../workbench/resources/js/types/data/testing/workbench/app/http/resources';
import type { SerializedPostResource as EnumResolvedPost } from '../../workbench/resources/js/types/data/testing/workbench/app/models';

type Assert<T extends true> = T;

export type HiddenContentIsAbsent = Assert<'content' extends keyof SerializedPostResource ? false : true>;
export type ModelVariantIsUnchanged = Assert<'content' extends keyof EnumResolvedPost ? true : false>;
export type MetadataIsPresent = Assert<'meta' extends keyof SerializedPostResource ? true : false>;
export type LoadedPeerIsOptional = Assert<{} extends Pick<SerializedPostResource, 'peer'> ? true : false>;
export type CyclicPeerCanBeNull = Assert<null extends SerializedPostResource['peer'] ? true : false>;
export type PeerUsesSpecificPayload = Assert<NonNullable<SerializedPostResource['peer']> extends SerializedChildPostResource ? true : false>;
