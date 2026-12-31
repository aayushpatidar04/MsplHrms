<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { date } from '@/lib/format';
import { useForm } from '@inertiajs/vue3';
const props = defineProps<{ survey: any; questions: any[]; answered: boolean; results: any }>();
const form = useForm<{ answers: Record<string, string> }>({ answers: {} });
</script>

<template>
    <PageHeader :title="survey.title"><template #sub><p class="text-sm text-muted-foreground">Open until {{ date(survey.closes_on) }}. {{ survey.is_anonymous ? 'Anonymous: your name is not stored with your answers.' : 'Your name is stored with your answers.' }}</p></template></PageHeader>
    <p v-if="survey.description" class="mb-4 max-w-2xl">{{ survey.description }}</p>
    <p v-if="answered" class="panel max-w-2xl p-4 text-good">You have answered this survey. Thank you.</p>
    <form v-else class="panel max-w-2xl space-y-5 p-5" @submit.prevent="form.post(`/surveys/${props.survey.id}`)"><fieldset v-for="q in questions" :key="q.id"><legend class="mb-2 font-medium">{{ q.question }}</legend><div v-if="q.type === 'rating'" class="flex gap-4"><label v-for="n in 5" :key="n" class="flex items-center gap-1.5"><input v-model="form.answers[q.id]" type="radio" :value="String(n)" :name="`q${q.id}`" class="size-4 accent-primary" />{{ n }}</label></div><select v-else-if="q.type === 'choice'" v-model="form.answers[q.id]" class="field" :aria-label="q.question"><option v-for="o in q.options ?? []" :key="o">{{ o }}</option></select><textarea v-else v-model="form.answers[q.id]" class="field" :aria-label="q.question" /></fieldset><Button type="submit" :disabled="form.processing">Send answers</Button></form>
    <section v-if="results" class="panel mt-4 max-w-2xl p-5 text-sm"><h2 class="mb-2 font-semibold">{{ results.count }} responses</h2><p v-if="results.hidden" class="text-muted-foreground">Results appear after five responses, to protect anonymity.</p><div v-for="q in results.questions ?? []" :key="q.question" class="mt-3"><b>{{ q.question }}</b><p v-for="(n, a) in q.answers" :key="a">{{ a }}: {{ n }}</p></div></section>
</template>
