{{-- Rien d'affiché : lance la génération des bulletins ; si elle est déjà prise ailleurs, revérifie toutes les 5 secondes. --}}
<div hidden x-data="{
    actif: true,
    async init() {
        while (this.actif) {
            let encore = false;
            try {
                encore = await this.$wire.generer();
            } catch (erreur) {
                encore = false;
            }
            if (! this.actif) return;
            this.$wire.$dispatch('bulletins-avancent');
            if (! encore) return;
            await new Promise((suite) => setTimeout(suite, 5000));
        }
    },
    destroy() {
        this.actif = false;
    },
}"></div>
