import { type AsEnum } from '@tolki/ts';

import { Visibility } from '../../enums';
import type { CommentResource, UserResource } from '.';

/** @see Workbench\App\Http\Resources\ModelAttributesResource */
export interface ModelAttributesResource
{
    id: number;
    title: string;
    visibility: AsEnum<typeof Visibility> | null;
    author?: UserResource | null;
    comments?: (CommentResource | null)[] | null;
    context: string;
}
