import { type AsEnum } from '@tolki/ts';

import { Priority, Status, Visibility } from '../../enums';
import type { CategoryResource, CommentResource, ImageResource, SerializedChildPostResource, TagResource, UserResource } from '.';

/** @see Workbench\App\Models\SerializedPost */
export interface SerializedPostResource
{
    id: number;
    title: string;
    user_id: number;
    status: AsEnum<typeof Status>;
    published_at: string | null;
    metadata: Record<string, {title: string, content: string}>;
    rating: string | null;
    category: string;
    options: Record<string, string> | null;
    deleted_at: string | null;
    created_at: string | null;
    updated_at: string | null;
    category_id: number | null;
    visibility: AsEnum<typeof Visibility> | null;
    priority: AsEnum<typeof Priority> | null;
    word_count: number | null;
    reading_time_minutes: number | null;
    featured_image_url: string | null;
    is_pinned: boolean;
    peer?: SerializedChildPostResource | null;
    author?: UserResource | null;
    category_rel?: CategoryResource | null;
    comments?: (CommentResource | null)[] | null;
    tags?: (TagResource | null)[] | null;
    images?: (ImageResource | null)[] | null;
    attachment?: unknown | null;
    meta: { canonical: boolean };
}
