<?php
/**
 * Shortcode: [ivy_billing_calculator]
 * Trash Billing Payment Processor Fee Calculator
 * React-based calculator with tiered ACH/CC pricing.
 *
 * REMINDER: Update any posts/pages that used [wpcode id="11288"] to use [ivy_billing_calculator]
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_billing_calculator', 'ivyweb_billing_calculator_render' );

function ivyweb_billing_calculator_render() {
    ob_start();
    ?>
    <style>
        #trash-billing-root.calculator-card {
            font-family: 'Inter', sans-serif;
            background-color: #ffffff;
            border-radius: 1.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            width: 100%;
            max-width: 700px;
            position: relative;
            margin: 20px auto;
            box-sizing: border-box;
        }
        #trash-billing-root .column-title {
            font-size: 0.9rem;
            font-weight: 700;
            color: #475569;
            margin-bottom: 1.25rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 2px solid #f1f5f9;
            padding-bottom: 0.5rem;
        }
        #trash-billing-root .input-group { margin-bottom: 1.25rem; }
        #trash-billing-root .input-group label {
            font-weight: 600;
            color: #334155;
            margin-bottom: 0.4rem;
            display: block;
            font-size: 0.85rem;
        }
        #trash-billing-root .input-group input[type="number"] {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.75rem;
            font-size: 1rem;
            color: #1e293b;
            background-color: #f8fafc;
            transition: all 0.2s ease;
        }
        #trash-billing-root .input-group input[type="number"]:focus {
            outline: none;
            border-color: #3b82f6;
            background-color: #ffffff;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
        }
        #trash-billing-root .results-section {
            background-color: #f0f9ff;
            border: 1px solid #bae6fd;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-top: 1.5rem;
        }
        .modal-overlay {
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background-color: rgba(15, 23, 42, 0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s ease;
        }
        .modal-overlay.visible { opacity: 1; pointer-events: auto; }
        .modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: 1rem;
            width: 450px;
            max-width: 90%;
            position: relative;
        }
        input[type=number]::-webkit-inner-spin-button,
        input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        input[type=number] { -moz-appearance: textfield; }
    </style>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>

    <div id="trash-billing-root"></div>

    <script crossorigin src="https://unpkg.com/react@18/umd/react.production.min.js"></script>
    <script crossorigin src="https://unpkg.com/react-dom@18/umd/react-dom.production.min.js"></script>
    <script crossorigin src="https://unpkg.com/@babel/standalone/babel.min.js"></script>

    <script type="text/babel">
        const TrashBillingFeeApp = () => {
            const [achCount, setAchCount] = React.useState('');
            const [achVolume, setAchVolume] = React.useState('');
            const [ccCount, setCcCount] = React.useState('');
            const [ccVolume, setCcVolume] = React.useState('');
            const [showHelpModal, setShowHelpModal] = React.useState(false);
            const [results, setResults] = React.useState({
                totalTransCount: 0,
                totalTransFee: 0,
                ccPercentFee: 0,
                totalMonthlyFee: 0,
                currentRate: 0.35,
                currentPercent: 2.95
            });

            React.useEffect(() => { calculateFees(); }, [achCount, achVolume, ccCount, ccVolume]);

            const calculateFees = () => {
                const aCount = parseInt(achCount) || 0;
                const cCount = parseInt(ccCount) || 0;
                const cVolume = parseFloat(ccVolume) || 0;
                const totalCount = aCount + cCount;

                let rate = 0.35, percent = 2.95;
                if (totalCount >= 3000)      { rate = 0.15; percent = 2.05; }
                else if (totalCount >= 2000) { rate = 0.15; percent = 2.45; }
                else if (totalCount >= 1500) { rate = 0.20; percent = 2.45; }
                else if (totalCount >= 1000) { rate = 0.25; percent = 2.95; }
                else if (totalCount >= 500)  { rate = 0.30; percent = 2.95; }

                const totalTransFee = totalCount * rate;
                const ccPercentFee  = cVolume * (percent / 100);

                setResults({
                    totalTransCount: totalCount,
                    totalTransFee,
                    ccPercentFee,
                    totalMonthlyFee: totalTransFee + ccPercentFee,
                    currentRate: rate,
                    currentPercent: percent
                });
            };

            return (
                <div className="flex flex-col h-full">
                    <header className="mb-8 text-center">
                        <h1 className="text-3xl font-extrabold text-slate-800 tracking-tight">Processing Fee Calculator</h1>
                        <p className="text-slate-500 mt-2">Enter your monthly transaction totals to estimate fees.</p>
                    </header>

                    <button onClick={() => setShowHelpModal(true)}
                        className="absolute top-6 right-6 w-8 h-8 flex items-center justify-center bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 rounded-full transition-colors font-bold">
                        ?
                    </button>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-8 mb-4">
                        <div className="bg-slate-50 p-5 rounded-xl border border-slate-100">
                            <h3 className="column-title text-blue-600">ACH Payments</h3>
                            <div className="input-group">
                                <label>Monthly ACH Transactions</label>
                                <input type="number" value={achCount} onChange={e => setAchCount(e.target.value)} placeholder="0" />
                            </div>
                            <div className="input-group">
                                <label>Monthly ACH Volume ($)</label>
                                <input type="number" value={achVolume} onChange={e => setAchVolume(e.target.value)} placeholder="0.00" />
                            </div>
                        </div>
                        <div className="bg-slate-50 p-5 rounded-xl border border-slate-100">
                            <h3 className="column-title text-indigo-600">Credit Card Payments</h3>
                            <div className="input-group">
                                <label>Monthly CC Transactions</label>
                                <input type="number" value={ccCount} onChange={e => setCcCount(e.target.value)} placeholder="0" />
                            </div>
                            <div className="input-group">
                                <label>Monthly CC Volume ($)</label>
                                <input type="number" value={ccVolume} onChange={e => setCcVolume(e.target.value)} placeholder="0.00" />
                            </div>
                        </div>
                    </div>

                    <div className="results-section">
                        <div className="space-y-4">
                            <div className="flex justify-between items-center text-sm text-slate-500 border-b border-sky-200 pb-2">
                                <span>Combined Monthly Transactions:</span>
                                <span className="font-bold">{results.totalTransCount}</span>
                            </div>
                            <div className="flex justify-between items-center">
                                <span className="text-slate-700 font-medium text-lg">Per Transaction Fee (${results.currentRate.toFixed(2)}):</span>
                                <span className="font-bold text-slate-900 text-lg">${results.totalTransFee.toLocaleString(undefined, {minimumFractionDigits:2})}</span>
                            </div>
                            <div className="flex justify-between items-center">
                                <span className="text-slate-700 font-medium text-lg">CC Volume Fee ({results.currentPercent}%):</span>
                                <span className="font-bold text-slate-900 text-lg">${results.ccPercentFee.toLocaleString(undefined, {minimumFractionDigits:2})}</span>
                            </div>
                            <div className="pt-4 border-t-2 border-sky-200 flex justify-between items-center">
                                <span className="text-xl font-extrabold text-blue-900">Total Estimated Fee:</span>
                                <span className="text-3xl font-black text-blue-600">${results.totalMonthlyFee.toLocaleString(undefined, {minimumFractionDigits:2})}</span>
                            </div>
                        </div>
                    </div>

                    <div className="mt-8">
                        <p className="text-[11px] font-bold text-slate-400 mb-3 uppercase tracking-widest text-center">Volume Discount Tiers</p>
                        <div className="grid grid-cols-3 gap-1 text-[11px] text-center bg-white p-3 rounded-lg border border-slate-200 shadow-sm">
                            <div className="font-bold text-slate-600 pb-1 border-b">Total Items</div>
                            <div className="font-bold text-slate-600 pb-1 border-b">Flat Rate</div>
                            <div className="font-bold text-slate-600 pb-1 border-b">CC % Fee</div>
                            <div className="py-1">0 - 499</div><div className="py-1">$0.35</div><div className="py-1">2.95%</div>
                            <div className="py-1 bg-slate-50">500 - 999</div><div className="py-1 bg-slate-50">$0.30</div><div className="py-1 bg-slate-50">2.95%</div>
                            <div className="py-1">1000 - 1499</div><div className="py-1">$0.25</div><div className="py-1">2.95%</div>
                            <div className="py-1 bg-slate-50">1500 - 1999</div><div className="py-1 bg-slate-50">$0.20</div><div className="py-1 bg-slate-50">2.45%</div>
                            <div className="py-1">2000 - 2999</div><div className="py-1">$0.15</div><div className="py-1">2.45%</div>
                            <div className="py-1 bg-slate-50">3000+</div><div className="py-1 bg-slate-50">$0.15</div><div className="py-1 bg-slate-50">2.05%</div>
                        </div>
                    </div>

                    {showHelpModal && (
                        <div className="modal-overlay visible open">
                            <div className="modal-content">
                                <button onClick={() => setShowHelpModal(false)}
                                    className="absolute top-4 right-4 text-slate-400 hover:text-slate-600 text-2xl">&times;</button>
                                <h2 className="text-xl font-bold text-slate-800 mb-4 border-b pb-2">How it works</h2>
                                <ul className="text-sm text-slate-600 space-y-3 list-disc pl-4">
                                    <li><strong>Tiers:</strong> Your total monthly transactions (ACH + Credit Card) determine which pricing tier you fall into.</li>
                                    <li><strong>Flat Fee:</strong> Every single transaction (both ACH and CC) is charged the "Flat Rate" for your tier.</li>
                                    <li><strong>Percentage Fee:</strong> Only your <strong>Credit Card Volume ($)</strong> is charged the additional percentage fee.</li>
                                </ul>
                            </div>
                        </div>
                    )}
                </div>
            );
        };

        const rootElement = document.getElementById('trash-billing-root');
        if (rootElement) {
            rootElement.classList.add('calculator-card');
            ReactDOM.createRoot(rootElement).render(<TrashBillingFeeApp />);
        }
    </script>
    <?php
    return ob_get_clean();
}
