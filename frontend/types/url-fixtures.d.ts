// Tipagem das fixtures JSON de paridade de url() geradas pelo PHP real (tests/Integration/Frontend/url-fixtures.json).
declare module '../../tests/Integration/Frontend/url-fixtures.json' {
    interface UrlParityFixtureCase {
        name: string;
        baseUrl: string;
        route: string;
        params: Record<string, unknown>;
        expected: string;
    }

    const fixtures: {
        _comment: string;
        cases: UrlParityFixtureCase[];
    };

    export default fixtures;
}

interface ImportMeta {
    glob(pattern: string, options: { eager: true }): Record<string, Record<string, unknown>>;
}
