import axios from 'axios';

export type Opt = { id: number; name: string };

// Many parcels ask for the same lists, so each is fetched once per page visit.
const cache = new Map<string, Promise<Opt[]>>();

export function cachedGeo(url: string, id: string, name: string): Promise<Opt[]> {
    let list = cache.get(url);
    if (!list) {
        list = axios.get(url).then(
            ({ data }) => (data.data ?? []).map((r: any) => ({ id: r[id], name: r[name] })),
            () => (cache.delete(url), []),
        );
        cache.set(url, list);
    }
    return list;
}
