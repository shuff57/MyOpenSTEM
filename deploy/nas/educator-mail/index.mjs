const encoder = new TextEncoder();
const reviewUrl = 'https://hw.oerbookshelf.app/admin/approvepending2.php?from=home';

export default {
    async fetch(request, env) {
        if (new URL(request.url).pathname !== '/send') {
            return new Response(null, { status: 404 });
        }
        if (request.method !== 'POST') {
            return new Response(null, { status: 405, headers: { Allow: 'POST' } });
        }
        const supplied = encoder.encode(request.headers.get('Authorization') ?? '');
        const expected = encoder.encode(`Bearer ${env.REQUEST_MAIL_TOKEN}`);
        if (!env.REQUEST_MAIL_TOKEN || supplied.byteLength !== expected.byteLength ||
            !crypto.subtle.timingSafeEqual(supplied, expected)
        ) {
            return new Response(null, { status: 401 });
        }

        let event;
        try {
            event = await request.json();
        } catch {
            return new Response(null, { status: 400 });
        }
        const test = event?.test === true;
        const requestId = event?.requestId;
        if (!test && (!Number.isSafeInteger(requestId) || requestId < 1)) {
            return new Response(null, { status: 400 });
        }

        try {
            await env.EDUCATOR_MAIL.send({
                from: { email: 'noreply@oerbookshelf.app', name: 'MyOpenSTEM' },
                to: env.EDUCATOR_MAIL_RECIPIENT,
                subject: test ? 'MyOpenSTEM educator email test' : 'New MyOpenSTEM educator request',
                text: test
                    ? 'This confirms MyOpenSTEM educator alerts can reach your inbox. No educator request was created.'
                    : `Educator request #${requestId} is waiting for your review.\n\n${reviewUrl}`,
            });
            return new Response(null, { status: 202 });
        } catch (error) {
            console.error('MyOpenSTEM educator email failed', error?.code ?? 'send_failed');
            return new Response(null, { status: 502 });
        }
    },
};
