<style>
    /* ── Animated ReceiptPrinter Chassis & Stepped Paper Feed ── */
    .rp-root {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        width: 100%;
        max-width: 420px;
        margin: 0 auto;
    }

    .rp-machine {
        position: relative;
        width: 100%;
        border-radius: 1.35rem;
        border: 1px solid #334155;
        background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
        padding: 0.75rem 0.75rem 1.75rem 0.75rem;
        box-shadow: 0 20px 36px -18px rgba(2, 6, 23, 0.75), inset 0 1px 0 rgba(255, 255, 255, 0.12);
        z-index: 2;
    }

    .rp-screen {
        border-radius: 0.75rem;
        border: 1px solid #020617;
        background: #020617;
        padding: 0.75rem 1rem;
        color: #f1f5f9;
        display: flex;
        align-items: center;
        gap: 0.6rem;
        font-size: 0.8rem;
        font-weight: 600;
        box-shadow: inset 0 0 18px rgba(0, 0, 0, 0.75);
    }

    .rp-slot {
        position: absolute;
        left: 1.5rem;
        right: 1.5rem;
        bottom: 0.75rem;
        height: 0.45rem;
        border-radius: 0.25rem;
        background: #020617;
        border: 1px solid #0f172a;
        z-index: 5;
    }

    .rp-output {
        position: relative;
        z-index: 4;
        margin-top: -0.9rem;
        width: 92%;
        max-height: 74vh;
        overflow-y: auto;
        overflow-x: hidden;
        padding: 0 0.5rem 0.75rem 0.5rem;
    }

    .rp-paper-anim {
        animation: rpBladeSteppedFeed 1.4s linear forwards;
    }

    .rp-paper {
        background: #ffffff;
        color: #000000;
        padding: 1.5rem 1.25rem 1.75rem 1.25rem;
        box-shadow: 0 12px 28px rgba(0, 0, 0, 0.28);
        clip-path: polygon(
            0 0, 100% 0, 100% calc(100% - 4px),
            97.5% 100%, 95% calc(100% - 4px), 92.5% 100%, 90% calc(100% - 4px),
            87.5% 100%, 85% calc(100% - 4px), 82.5% 100%, 80% calc(100% - 4px),
            77.5% 100%, 75% calc(100% - 4px), 72.5% 100%, 70% calc(100% - 4px),
            67.5% 100%, 65% calc(100% - 4px), 62.5% 100%, 60% calc(100% - 4px),
            57.5% 100%, 55% calc(100% - 4px), 52.5% 100%, 50% calc(100% - 4px),
            47.5% 100%, 45% calc(100% - 4px), 42.5% 100%, 40% calc(100% - 4px),
            37.5% 100%, 35% calc(100% - 4px), 32.5% 100%, 30% calc(100% - 4px),
            27.5% 100%, 25% calc(100% - 4px), 22.5% 100%, 20% calc(100% - 4px),
            17.5% 100%, 15% calc(100% - 4px), 12.5% 100%, 10% calc(100% - 4px),
            7.5% 100%, 5% calc(100% - 4px), 2.5% 100%, 0 calc(100% - 4px)
        );
    }

    @keyframes rpBladeSteppedFeed {
        0% { transform: translateY(-60%); opacity: 0.2; }
        20%, 25% { transform: translateY(-45%); opacity: 1; }
        45%, 50% { transform: translateY(-28%); }
        70%, 75% { transform: translateY(-12%); }
        100% { transform: translateY(0%); opacity: 1; }
    }

    @keyframes rpSpin {
        to { transform: rotate(360deg); }
    }

    .rp-spinner {
        width: 16px;
        height: 16px;
        border: 2px solid rgba(241, 245, 249, 0.25);
        border-top-color: #34d399;
        border-radius: 50%;
        animation: rpSpin 0.8s linear infinite;
        flex-shrink: 0;
    }

    @media (prefers-reduced-motion: reduce) {
        .rp-paper-anim, .rp-spinner {
            animation: none !important;
            transform: none !important;
        }
    }
</style>
