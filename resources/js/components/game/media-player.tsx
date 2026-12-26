import { type GameMedia } from '@/types/game';
import { useEffect, useRef } from 'react';

interface MediaPlayerProps {
    media: GameMedia;
    className?: string;
    large?: boolean;
}

function extractYoutubeId(url: string): string | null {
    const patterns = [
        /[?&]v=([A-Za-z0-9_-]{11})/,
        /youtu\.be\/([A-Za-z0-9_-]{11})/,
        /youtube\.com\/embed\/([A-Za-z0-9_-]{11})/,
        /youtube\.com\/shorts\/([A-Za-z0-9_-]{11})/,
    ];

    for (const pattern of patterns) {
        const match = url.match(pattern);
        if (match?.[1]) return match[1];
    }

    return null;
}

export function MediaPlayer({ media, className = '', large = false }: MediaPlayerProps) {
    const audioRef = useRef<HTMLAudioElement>(null);
    const videoRef = useRef<HTMLVideoElement>(null);

    useEffect(() => {
        const el = media.type === 'audio' ? audioRef.current : media.type === 'video' ? videoRef.current : null;
        if (!el) return;

        const startSec = media.start_sec ?? 0;
        const endSec = media.end_sec;

        const handleLoaded = () => {
            if (startSec > 0) {
                el.currentTime = startSec;
            }
            el.play().catch(() => {
                // Autoplay may be blocked until user interaction
            });
        };

        const handleTimeUpdate = () => {
            if (endSec !== null && endSec > startSec && el.currentTime >= endSec) {
                el.pause();
            }
        };

        el.addEventListener('loadedmetadata', handleLoaded);
        el.addEventListener('timeupdate', handleTimeUpdate);

        return () => {
            el.removeEventListener('loadedmetadata', handleLoaded);
            el.removeEventListener('timeupdate', handleTimeUpdate);
        };
    }, [media]);

    if (media.type === 'image') {
        return (
            <img
                src={media.url}
                alt=""
                className={`${large ? 'max-h-[66vh] max-w-full' : 'max-h-72'} rounded-xl object-contain shadow-2xl ${className}`}
            />
        );
    }

    if (media.type === 'audio') {
        return (
            <div className={`w-full max-w-md rounded-xl bg-slate-800/80 p-4 ${className}`}>
                <audio ref={audioRef} src={media.url} controls className="w-full" />
            </div>
        );
    }

    if (media.type === 'video') {
        return (
            <video
                ref={videoRef}
                src={media.url}
                controls
                playsInline
                className={`${large ? 'max-h-[66vh] max-w-full' : 'max-h-72'} rounded-xl shadow-2xl ${className}`}
            />
        );
    }

    if (media.type === 'youtube') {
        const videoId = extractYoutubeId(media.url);
        if (!videoId) return null;

        const params = new URLSearchParams({
            autoplay: '1',
            rel: '0',
            modestbranding: '1',
        });
        if (media.start_sec !== null && media.start_sec > 0) {
            params.set('start', String(media.start_sec));
        }
        if (media.end_sec !== null && media.end_sec > 0) {
            params.set('end', String(media.end_sec));
        }

        return (
            <div className={`aspect-video w-full max-w-2xl overflow-hidden rounded-xl shadow-xl ${className}`}>
                <iframe
                    src={`https://www.youtube.com/embed/${videoId}?${params.toString()}`}
                    title="YouTube video"
                    allow="autoplay; encrypted-media; picture-in-picture"
                    allowFullScreen
                    className="h-full w-full border-0"
                />
            </div>
        );
    }

    return null;
}
