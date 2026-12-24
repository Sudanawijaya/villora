import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, Eye, EyeOff } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import Portal from '../layouts/Portal';
import { copy } from '../locales/id';

const inputStyle = 'mt-2 h-13 w-full rounded-xl border border-black/20 bg-white px-4 font-normal text-base aria-invalid:border-red-700';

export default function Login() {
    const [visible, setVisible] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '', password: '', remember: false,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (processing) return;
        post('/login', { onFinish: () => reset('password') });
    }

    return (
        <Portal>
            <Head title={copy.signIn} />
            <h1 className="font-display text-4xl font-medium tracking-tight text-pine sm:text-[42px]">{copy.welcome}</h1>
            <p className="mt-3 text-sm leading-6 text-neutral-600">{copy.hint}</p>
            <form onSubmit={submit} className="mt-9 text-sm font-semibold">
                <label htmlFor="email">{copy.email}</label>
                <input id="email" name="email" type="email" autoComplete="username" required
                    className={inputStyle} value={data.email} onChange={e => setData('email', e.target.value)}
                    aria-invalid={!!errors.email} aria-describedby={errors.email ? 'email-error' : undefined} />
                {errors.email && <p id="email-error" role="alert" className="mt-2 text-red-800">{errors.email}</p>}
                <label htmlFor="password" className="mt-6 block">{copy.password}</label>
                <div className="relative">
                    <input id="password" name="password" type={visible ? 'text' : 'password'} autoComplete="current-password" required
                        className={inputStyle + ' pr-14'} value={data.password} onChange={e => setData('password', e.target.value)}
                        aria-invalid={!!errors.password} aria-describedby={errors.password ? 'password-error' : undefined} />
                    <button type="button" aria-label={visible ? copy.hide : copy.show} onClick={() => setVisible(v => !v)}
                        className="absolute right-1 bottom-1 grid size-11 place-items-center rounded-lg text-pine">
                        {visible ? <EyeOff size={19} /> : <Eye size={19} />}
                    </button>
                </div>
                {errors.password && <p id="password-error" role="alert" className="mt-2 text-red-800">{errors.password}</p>}
                <label className="mt-2 flex min-h-11 w-fit cursor-pointer items-center gap-2 font-medium">
                    <input type="checkbox" name="remember" checked={data.remember} onChange={e => setData('remember', e.target.checked)}
                        className="size-4 accent-pine" />
                    {copy.remember}
                </label>
                <button type="submit" disabled={processing} className="mt-5 flex h-13 w-full items-center justify-center gap-3 rounded-xl bg-pine text-white hover:bg-[#20594d] disabled:opacity-60">
                    {processing ? copy.submitting : copy.signIn} <ArrowRight size={18} />
                </button>
            </form>
        </Portal>
    );
}
