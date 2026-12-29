<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

// What drust really does with an app: drust/src/edge_gateway/python_process.rs.
const { t } = useI18n();

const examples = [
    {
        key: 'flask',
        label: 'Flask',
        entry: 'app:app',
        files: [
            ['requirements.txt', 'flask'],
            ['app.py', `from flask import Flask

app = Flask(__name__)


@app.get("/")
def home():
    return {"ok": True}`],
        ],
    },
    {
        key: 'fastapi',
        label: 'FastAPI',
        entry: 'main:app',
        files: [
            ['requirements.txt', 'fastapi'],
            ['main.py', `from fastapi import FastAPI

app = FastAPI()


@app.get("/")
async def home():
    return {"ok": True}`],
        ],
    },
    {
        key: 'django',
        label: 'Django',
        entry: 'mysite.wsgi:application',
        files: [
            ['requirements.txt', 'django'],
            ['mysite/settings.py', `import os

DEBUG = os.environ.get("APP_ENV") == "development"
ALLOWED_HOSTS = ["example.com", "127.0.0.1"]`],
        ],
    },
    {
        key: 'queue',
        label: 'Queue worker',
        entry: 'app:app',
        files: [
            ['requirements.txt', 'flask'],
            ['app.py', `import atexit
import threading

from flask import Flask

app = Flask(__name__)
stop = threading.Event()


def next_job():
    """Claim one job from your database or Redis; None when the queue is empty.
    Every worker calls this, so the claim must be atomic."""
    return None


def run(job):
    print("running", job)


def loop():
    while not stop.is_set():
        try:
            job = next_job()
            if job is not None:
                run(job)
                continue
        except Exception as error:
            print("job failed:", error)
        stop.wait(5)


thread = threading.Thread(target=loop, daemon=True)
thread.start()


@atexit.register
def shutdown():
    stop.set()
    thread.join(timeout=20)


@app.get("/")
def status():
    return {"worker": thread.is_alive()}`],
        ],
    },
];

const notes = ['folder', 'packages', 'port', 'env', 'workers', 'cores', 'queue', 'logs', 'publish'];
const icons = {
    folder: 'bi-folder2-open', packages: 'bi-box-seam', port: 'bi-ethernet', env: 'bi-sliders', workers: 'bi-people',
    cores: 'bi-cpu', queue: 'bi-stack', logs: 'bi-journal-text', publish: 'bi-globe2',
};

const selected = ref('flask');
const example = computed(() => examples.find((item) => item.key === selected.value));
</script>

<template>
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
        <h2 class="flex items-center gap-2 font-semibold"><i class="bi bi-book text-sky-600"></i>{{ t('pythonApps.guide.title') }}</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ t('pythonApps.guide.subtitle') }}</p>

        <div class="mt-4 grid gap-6 lg:grid-cols-2">
            <ul class="space-y-3">
                <li v-for="note in notes" :key="note" class="flex gap-3">
                    <i class="bi mt-0.5 text-slate-400" :class="icons[note]"></i>
                    <div class="min-w-0">
                        <p class="text-sm font-medium">{{ t(`pythonApps.guide.${note}.title`) }}</p>
                        <p class="mt-0.5 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ t(`pythonApps.guide.${note}.text`) }}</p>
                    </div>
                </li>
            </ul>

            <div class="min-w-0">
                <div class="flex flex-wrap gap-1">
                    <button v-for="item in examples" :key="item.key" type="button" :aria-pressed="item.key === selected"
                        class="rounded-md px-3 py-1.5 text-xs font-medium"
                        :class="item.key === selected ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'"
                        @click="selected = item.key">{{ item.label }}</button>
                </div>
                <div v-for="[file, code] in example.files" :key="`${example.key}-${file}`" class="mt-3" dir="ltr">
                    <p class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ file }}</p>
                    <pre class="mt-1 max-h-96 overflow-auto rounded-lg bg-slate-950 p-3 text-xs leading-relaxed text-slate-200"><code>{{ code }}</code></pre>
                </div>
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">{{ t('pythonApps.guide.entry') }} <code class="rounded bg-slate-100 px-1.5 py-0.5 text-slate-700 dark:bg-slate-900 dark:text-slate-200">{{ example.entry }}</code></p>
            </div>
        </div>
    </section>
</template>
