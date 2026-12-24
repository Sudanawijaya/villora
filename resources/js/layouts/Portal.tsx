import type { ReactNode } from 'react';
import { copy } from '../locales/id';

export default function Portal({ children }: { children: ReactNode }) {
    return (
        <main className="grid grid-rows-[auto_1fr] min-h-dvh lg:grid-rows-1 lg:grid-cols-[52%_48%]">
            <div className="relative m-3 h-44 overflow-hidden rounded-2xl bg-pine sm:h-60 lg:m-5 lg:mr-0 lg:h-auto">
                <img src="/images/villa.webp" alt="" className="absolute inset-0 size-full object-cover object-[44%_53%]" />
                <div className="absolute inset-0 bg-linear-to-b from-black/55 via-transparent to-pine/20" />
                <div className="relative flex items-center gap-3 p-6 text-white sm:p-10">
                    <span aria-hidden="true" className="grid size-10 place-items-center rounded-t-full border border-white/75 font-display text-2xl">V</span>
                    <span className="font-display text-3xl font-medium tracking-tight">{copy.brand}</span>
                </div>
            </div>
            <div className="flex flex-col justify-center px-6 py-8 sm:px-12 lg:py-16">
                <div className="mx-auto w-full max-w-sm">
                    <p className="mb-5 flex items-center gap-3 text-[11px] font-bold tracking-[0.18em] text-pine uppercase">
                        <span className="h-px w-8 bg-[#aa8648]" />{copy.portal}
                    </p>
                    {children}
                </div>
            </div>
        </main>
    );
}
