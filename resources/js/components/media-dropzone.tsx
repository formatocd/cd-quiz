import { Button } from '@/components/ui/button';
import { LoaderCircle, RefreshCw, UploadCloud, X } from 'lucide-react';
import { ChangeEvent, DragEvent, useRef, useState } from 'react';

type PreviewType = 'none' | 'image' | 'audio' | 'video' | 'youtube';

interface MediaDropzoneProps {
    accept: string;
    uploading?: boolean;
    previewType: PreviewType;
    previewUrl?: string | null;
    label: string;
    hint?: string;
    removeLabel: string;
    onFileSelected: (file: File) => void;
    onRemove?: () => void;
    compact?: boolean;
}

export function MediaDropzone({
    accept,
    uploading = false,
    previewType,
    previewUrl,
    label,
    hint,
    removeLabel,
    onFileSelected,
    onRemove,
    compact = false,
}: MediaDropzoneProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);

    const handleDragOver = (e: DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.stopPropagation();
        if (!dragging) setDragging(true);
    };

    const handleDragLeave = (e: DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.stopPropagation();
        setDragging(false);
    };

    const handleDrop = (e: DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.stopPropagation();
        setDragging(false);

        const file = e.dataTransfer.files?.[0];
        if (file) {
            onFileSelected(file);
        }
    };

    const handleChange = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            onFileSelected(file);
        }
        e.target.value = '';
    };

    const hasPreview = Boolean(previewUrl && previewType !== 'none' && previewType !== 'youtube');

    if (hasPreview) {
        return (
            <div
                onDragOver={handleDragOver}
                onDragLeave={handleDragLeave}
                onDrop={handleDrop}
                className={`group relative overflow-hidden rounded-lg border bg-muted/30 transition ${
                    dragging ? 'ring-2 ring-primary' : ''
                }`}
            >
                <input ref={inputRef} type="file" accept={accept} className="hidden" onChange={handleChange} />

                {previewType === 'image' && (
                    <div className="relative flex items-center justify-center bg-black/40">
                        <img
                            src={previewUrl!}
                            alt=""
                            className={`w-full object-contain ${compact ? 'h-44' : 'h-48'}`}
                        />
                        <div className="absolute top-2 right-2 flex gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                className="h-7 px-2 text-xs shadow"
                                disabled={uploading}
                                onClick={() => inputRef.current?.click()}
                            >
                                {uploading ? <LoaderCircle className="h-3.5 w-3.5 animate-spin" /> : <RefreshCw className="mr-1 h-3.5 w-3.5" />}
                                Cambiar
                            </Button>
                            {onRemove && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    className="h-7 px-2 text-xs shadow"
                                    onClick={onRemove}
                                    title={removeLabel}
                                >
                                    <X className="h-3.5 w-3.5" />
                                </Button>
                            )}
                        </div>
                    </div>
                )}

                {previewType === 'audio' && (
                    <div className="flex flex-wrap items-center justify-between gap-2 p-3">
                        <audio src={previewUrl!} controls className="h-9 flex-1" />
                        <div className="flex gap-1">
                            <Button type="button" size="sm" variant="outline" className="h-8 text-xs" onClick={() => inputRef.current?.click()}>
                                <RefreshCw className="mr-1 h-3.5 w-3.5" />
                                Cambiar
                            </Button>
                            {onRemove && (
                                <Button type="button" size="sm" variant="ghost" className="h-8 text-xs" onClick={onRemove}>
                                    <X className="h-3.5 w-3.5" />
                                </Button>
                            )}
                        </div>
                    </div>
                )}

                {previewType === 'video' && (
                    <div className="relative bg-black/40">
                        <video src={previewUrl!} controls className="h-44 w-full object-contain" />
                        <div className="absolute top-2 right-2 flex gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                className="h-7 px-2 text-xs shadow"
                                onClick={() => inputRef.current?.click()}
                            >
                                <RefreshCw className="mr-1 h-3.5 w-3.5" />
                                Cambiar
                            </Button>
                            {onRemove && (
                                <Button type="button" size="sm" variant="destructive" className="h-7 px-2 text-xs shadow" onClick={onRemove}>
                                    <X className="h-3.5 w-3.5" />
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>
        );
    }

    return (
        <div
            role="button"
            tabIndex={0}
            onClick={() => !uploading && inputRef.current?.click()}
            onKeyDown={(e) => {
                if ((e.key === 'Enter' || e.key === ' ') && !uploading) {
                    e.preventDefault();
                    inputRef.current?.click();
                }
            }}
            onDragOver={handleDragOver}
            onDragLeave={handleDragLeave}
            onDrop={handleDrop}
            className={`flex cursor-pointer items-center justify-center gap-2.5 rounded-lg border border-dashed px-3 py-2.5 text-left transition ${
                dragging
                    ? 'border-primary bg-primary/10'
                    : 'border-muted-foreground/30 hover:border-primary/60 hover:bg-muted/40'
            }`}
        >
            <input ref={inputRef} type="file" accept={accept} className="hidden" onChange={handleChange} />
            {uploading ? (
                <LoaderCircle className="text-muted-foreground h-4 w-4 shrink-0 animate-spin" />
            ) : (
                <UploadCloud className="text-muted-foreground h-4 w-4 shrink-0" />
            )}
            <div className="min-w-0">
                <div className="truncate text-xs font-medium">{label}</div>
                {hint && <div className="text-muted-foreground truncate text-[11px]">{hint}</div>}
            </div>
        </div>
    );
}
