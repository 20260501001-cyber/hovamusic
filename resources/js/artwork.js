// Kapak oluşturucu: form değiştikçe sunucudan önizleme ister (fotoğraf dahil).
function artworkMaker({ url, failed }) {
    return {
        src: null,
        loading: false,
        error: null,
        timer: null,
        controller: null,

        init() {
            this.refresh();
        },

        queue() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.refresh(), 350);
        },

        async refresh() {
            this.controller?.abort();
            this.controller = new AbortController();
            this.loading = true;

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body: new FormData(this.$refs.form),
                    headers: { Accept: 'application/json' },
                    signal: this.controller.signal,
                });

                if (response.status === 422) {
                    const body = await response.json();
                    this.error = Object.values(body.errors ?? {}).flat()[0] ?? failed;

                    return;
                }

                if (!response.ok) {
                    this.error = failed;

                    return;
                }

                const blob = await response.blob();

                if (this.src) {
                    URL.revokeObjectURL(this.src);
                }

                this.src = URL.createObjectURL(blob);
                this.error = null;
            } catch (exception) {
                if (exception.name !== 'AbortError') {
                    this.error = failed;
                }
            } finally {
                this.loading = false;
            }
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('hmArtworkMaker', artworkMaker);
});
