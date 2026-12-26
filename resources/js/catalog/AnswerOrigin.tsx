import { Check, Info } from 'lucide-react';
import '../../css/answer-origin.css';

export default function AnswerOrigin({
    model,
    fallback,
    en,
}: {
    model: string;
    fallback?: string | null;
    en: boolean;
}) {
    const gemini = model === 'gemini';
    const simulator = model === 'simulator';
    return (
        <span className="answer-origin">
            <span className="answer-origin-label">
                {gemini ? (
                    <Check size={13} aria-hidden="true" />
                ) : (
                    <Info size={13} aria-hidden="true" />
                )}
                {gemini
                    ? en ? 'AI assistant' : 'Asisten AI'
                    : simulator
                      ? en
                          ? 'Simulator'
                          : 'Simulasi'
                      : en
                        ? 'Local source'
                        : 'Sumber lokal'}
            </span>
            {fallback && (
                <span className="answer-origin-note">
                    {en
                        ? 'AI unavailable · answer from local source'
                        : 'AI tidak tersedia · jawaban dari sumber lokal'}
                </span>
            )}
        </span>
    );
}
