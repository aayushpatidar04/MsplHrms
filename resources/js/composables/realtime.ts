/** Pure rules for live updates, kept apart from the socket so they can be tested. */
export type Change = { event_id: string; topic: string; type: string | null; id: number | null; at: string };

/** Remembers recent event ids: the same event reaches a manager on several channels. */
export function createDeduper(limit = 200) {
    const seen: string[] = [];
    return (id: string) => {
        if (seen.includes(id)) return false;
        seen.push(id);
        if (seen.length > limit) seen.shift();
        return true;
    };
}

/** Bursts (everyone punching in at 9:30) become one refresh. */
export function createBatcher(run: (topics: string[]) => void, wait = 800) {
    let topics = new Set<string>();
    let timer: ReturnType<typeof setTimeout> | null = null;
    return (topic: string) => {
        topics.add(topic);
        timer ??= setTimeout(() => {
            const batch = [...topics];
            topics = new Set();
            timer = null;
            run(batch);
        }, wait);
    };
}
