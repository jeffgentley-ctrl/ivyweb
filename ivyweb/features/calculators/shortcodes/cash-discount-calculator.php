<?php
/**
 * Shortcode: [ivy_cash_discount_calculator]
 * Cash Discount Savings Calculator
 * React-based calculator for haulers evaluating the cash discount program.
 *
 * REMINDER: Update any posts/pages that used [wpcode id="11291"] to use [ivy_cash_discount_calculator]
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_cash_discount_calculator', 'ivyweb_cash_discount_calculator_render' );

function ivyweb_cash_discount_calculator_render() {
    ob_start();
    ?>
    <style>
        #cash-discount-hauler-root.calculator-card {
            font-family: 'Inter', sans-serif;
            background-color: #ffffff;
            border-radius: 1.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
            width: 100%;
            max-width: 600px;
            box-sizing: border-box;
            position: relative;
            margin: 20px auto;
        }
        #cash-discount-hauler-root .input-group label {
            font-weight: 600;
            color: #334155;
            margin-bottom: 0.25rem;
            display: block;
        }
        #cash-discount-hauler-root .input-group input[type="number"] {
            width: 100%;
            padding: 0.6rem 0.8rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.75rem;
            font-size: 1rem;
            color: #334155;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        #cash-discount-hauler-root .input-group input[type="number"]:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.3);
        }
        #cash-discount-hauler-root .results-section {
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 0.75rem;
            padding: 1.25rem;
            margin-top: 0.8rem;
            display: flex;
            flex-direction: column;
            gap: 0.6rem;
        }
        #cash-discount-hauler-root .results-section p {
            font-size: 1.05rem;
            color: #1e3a8a;
            font-weight: 500;
        }
        #cash-discount-hauler-root .results-section p span {
            font-weight: 700;
            color: #1d4ed8;
        }
        #cash-discount-hauler-root .section-header {
            font-size: 1.15rem;
            font-weight: 600;
            color: #4a5568;
            margin-top: 0.5rem;
            margin-bottom: 0.25rem;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 0.25rem;
        }
        .modal-overlay {
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background-color: rgba(0,0,0,0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s ease;
        }
        .modal-overlay.visible { opacity: 1; pointer-events: auto; }
        .modal-content {
            background-color: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            position: relative;
            max-width: 90%;
            width: 400px;
            max-height: 90vh;
            overflow-y: auto;
            transform: scale(0.9);
            transition: transform 0.3s ease;
        }
        .modal-overlay.visible .modal-content { transform: scale(1); }
        .close-button {
            position: absolute;
            top: 12px; right: 12px;
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6b7280;
        }
        .close-button:hover { color: #4b5563; }
        input[type=number]::-webkit-inner-spin-button,
        input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        input[type=number] { -moz-appearance: textfield; }
    </style>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>

    <div id="cash-discount-hauler-root"></div>

    <script crossorigin src="https://unpkg.com/react@18/umd/react.production.min.js"></script>
    <script crossorigin src="https://unpkg.com/@babel/standalone/babel.min.js"></script>
    <script crossorigin src="https://unpkg.com/react-dom@18/umd/react-dom.production.min.js"></script>

    <script type="text/babel">
        const CashDiscountHaulerApp = () => {
            const [avgAchAmount, setAvgAchAmount]           = React.useState('');
            const [avgCcAmount, setAvgCcAmount]             = React.useState('');
            const [numAchTransactions, setNumAchTransactions] = React.useState('');
            const [numCcTransactions, setNumCcTransactions]   = React.useState('');
            const [showHelpModal, setShowHelpModal]         = React.useState(false);
            const [animateHelpModal, setAnimateHelpModal]   = React.useState(false);

            const [totalPeriodVolume, setTotalPeriodVolume]               = React.useState(0);
            const [feesCombinedBeforeDiscount, setFeesCombinedBeforeDiscount] = React.useState(0);
            const [feesAch, setFeesAch]                                   = React.useState(0);
            const [feesCc, setFeesCc]                                     = React.useState(0);
            const [feesCombined, setFeesCombined]                         = React.useState(0);
            const [feesIfAllAch, setFeesIfAllAch]                         = React.useState(0);
            const [currentBasePerTransactionFee, setCurrentBasePerTransactionFee] = React.useState(0.35);
            const [currentBaseCcPercentageFee, setCurrentBaseCcPercentageFee]     = React.useState(0.0295);

            const cashDiscountAdditionalPerCcTransactionFee = 0.20;
            const haulerPriceIncreasePercentage = 0.03;

            React.useEffect(() => { calculateFees(); }, [avgAchAmount, avgCcAmount, numAchTransactions, numCcTransactions]);

            React.useEffect(() => {
                if (showHelpModal) {
                    const timer = setTimeout(() => setAnimateHelpModal(true), 10);
                    return () => clearTimeout(timer);
                } else {
                    setAnimateHelpModal(false);
                }
            }, [showHelpModal]);

            const getTieredFees = (total) => {
                let perTransFee = 0.35, ccPercentFee = 0.0295;
                if      (total >= 3000) { perTransFee = 0.15; ccPercentFee = 0.0205; }
                else if (total >= 2000) { perTransFee = 0.15; ccPercentFee = 0.0245; }
                else if (total >= 1500) { perTransFee = 0.20; ccPercentFee = 0.0245; }
                else if (total >= 1000) { perTransFee = 0.25; ccPercentFee = 0.0295; }
                else if (total >= 500)  { perTransFee = 0.30; ccPercentFee = 0.0295; }
                return { perTransaction: perTransFee, ccPercentage: ccPercentFee };
            };

            const calculateFees = () => {
                const achVol   = parseFloat(avgAchAmount) || 0;
                const ccVol    = parseFloat(avgCcAmount) || 0;
                const achTrans = parseInt(numAchTransactions) || 0;
                const ccTrans  = parseInt(numCcTransactions) || 0;
                const total    = achTrans + ccTrans;

                setTotalPeriodVolume(achVol + ccVol);

                const { perTransaction, ccPercentage } = getTieredFees(total);
                setCurrentBasePerTransactionFee(perTransaction);
                setCurrentBaseCcPercentageFee(ccPercentage);

                const feesAchBefore = achTrans * perTransaction;
                const feesCcBefore  = (ccTrans * perTransaction) + (ccVol * ccPercentage);
                setFeesCombinedBeforeDiscount(feesAchBefore + feesCcBefore);

                const calcFeesAch = achTrans * perTransaction;
                setFeesAch(calcFeesAch);

                const effectiveCcPerTrans   = perTransaction + cashDiscountAdditionalPerCcTransactionFee;
                const ccFixedFees           = ccTrans * effectiveCcPerTrans;
                const volForCcPct           = ccVol * (1 + haulerPriceIncreasePercentage);
                const ccPctFees             = volForCcPct * ccPercentage;
                let calcFeesCc              = ccFixedFees + ccPctFees - (ccVol * haulerPriceIncreasePercentage);
                setFeesCc(calcFeesCc);
                setFeesCombined(calcFeesAch + calcFeesCc);

                const { perTransaction: allAchRate } = getTieredFees(total);
                setFeesIfAllAch(total * allAchRate);
            };

            const fmt = (n) => n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            return (
                <div className="flex flex-col h-full">
                    <h1 className="text-3xl font-extrabold text-gray-800 mb-6 text-center">Cash Discount Savings Calculator</h1>
                    <p className="text-center text-gray-600 mb-6 text-base"><b>Enter the 3 month averages from the Haulers TBill tab</b></p>

                    <button onClick={() => setShowHelpModal(true)}
                        className="absolute top-4 right-4 bg-blue-100 hover:bg-blue-200 text-blue-800 font-bold py-2 px-3 rounded-full shadow-md transition duration-200 ease-in-out"
                        aria-label="Help">?</button>

                    <div className="flex flex-wrap -mx-2 mb-4">
                        <div className="w-full md:w-1/2 px-2 mb-4 md:mb-0">
                            <label className="block text-sm font-medium text-gray-700 mb-2">Average ACH Transaction Amount ($)</label>
                            <input type="number" value={avgAchAmount} onChange={e => setAvgAchAmount(e.target.value)}
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 transition duration-150 ease-in-out text-gray-800" />
                        </div>
                        <div className="w-full md:w-1/2 px-2">
                            <label className="block text-sm font-medium text-gray-700 mb-2">Average CC Transaction Amount ($)</label>
                            <input type="number" value={avgCcAmount} onChange={e => setAvgCcAmount(e.target.value)}
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 transition duration-150 ease-in-out text-gray-800" />
                        </div>
                    </div>

                    <div className="flex flex-wrap -mx-2 mb-4">
                        <div className="w-full md:w-1/2 px-2 mb-4 md:mb-0">
                            <label className="block text-sm font-medium text-gray-700 mb-2">Number of ACH Transactions (per month)</label>
                            <input type="number" value={numAchTransactions} onChange={e => setNumAchTransactions(e.target.value)}
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 transition duration-150 ease-in-out text-gray-800" />
                        </div>
                        <div className="w-full md:w-1/2 px-2">
                            <label className="block text-sm font-medium text-gray-700 mb-2">Number of CC Transactions (per month)</label>
                            <input type="number" value={numCcTransactions} onChange={e => setNumCcTransactions(e.target.value)}
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 transition duration-150 ease-in-out text-gray-800" />
                        </div>
                    </div>

                    <div className="bg-blue-50 border border-blue-200 p-6 rounded-lg">
                        <div className="text-gray-800 space-y-3">
                            <p className="flex justify-between items-center text-lg">
                                <span className="font-medium">Estimated Monthly Volume:</span>
                                <span className="font-bold text-indigo-700">${fmt(totalPeriodVolume)}</span>
                            </p>
                            <p className="flex justify-between items-center text-lg">
                                <span className="font-medium">Estimated Fees Before Cash Discounts:</span>
                                <span className="font-bold text-gray-600">${fmt(feesCombinedBeforeDiscount)}</span>
                            </p>
                            <hr className="border-blue-200" />
                            <h2 className="text-xl font-semibold text-blue-800 mb-4 text-center">Estimated Monthly Fees after Cash Discounts Applied</h2>
                            <p className="flex justify-between items-center text-lg">
                                <span className="font-medium">Fees for ACH Volume:</span>
                                <span className="font-bold text-green-700">${fmt(feesAch)}</span>
                            </p>
                            <p className="flex justify-between items-center text-lg">
                                <span className="font-medium">Fees for Credit Card Volume:</span>
                                <span className="font-bold text-red-700">${fmt(feesCc)}</span>
                            </p>
                            <p className="flex justify-between items-center text-lg">
                                <span className="font-medium">Total Monthly Fees (Cash Discount):</span>
                                <span className="font-bold text-purple-700">${fmt(feesCombined)}</span>
                            </p>
                            <p className="flex justify-between items-center text-lg bg-yellow-100 border-2 border-yellow-300 rounded-lg p-3">
                                <span className="font-bold text-lg">Monthly Savings from Cash Discount:</span>
                                <span className="font-bold text-emerald-700 text-lg">${fmt(feesCombinedBeforeDiscount - feesCombined)}</span>
                            </p>
                            <hr className="border-blue-200" />
                            <p className="flex justify-between items-center text-lg">
                                <span className="font-medium">Fees if All Transactions Were ACH:</span>
                                <span className="font-bold text-blue-700">${fmt(feesIfAllAch)}</span>
                            </p>
                        </div>
                    </div>

                    <div className="mt-4 text-center text-sm text-gray-600">
                        <p>Current Fees (based on transactions entered) with Cash Discount:</p>
                        <p>Flat fee: ${currentBasePerTransactionFee.toFixed(2)} per transaction
                            <span className="font-semibold text-blue-600"> (ACH)<br/>
                            ${currentBasePerTransactionFee.toFixed(2)} per transaction + ${cashDiscountAdditionalPerCcTransactionFee.toFixed(2)} cash discount add-on (Credit Card)</span>
                        </p>
                        <p>Credit Card Fee: {(currentBaseCcPercentageFee * 100).toFixed(2)}% of transaction amount
                            <span className="font-semibold text-blue-600"> (applied to volume + {(haulerPriceIncreasePercentage * 100).toFixed(0)}% hauler increase, then -{(haulerPriceIncreasePercentage * 100).toFixed(0)}% offset)</span>
                        </p>
                        <p className="mt-3 text-xs text-gray-500">
                            <strong className="text-gray-700">Tiered Pricing (based on TOTAL monthly transactions):</strong><br/>
                            Less than 500: $0.35 / 2.95% &nbsp;|&nbsp; 500–999: $0.30 / 2.95% &nbsp;|&nbsp; 1000–1499: $0.25 / 2.95%<br/>
                            1500–1999: $0.20 / 2.45% &nbsp;|&nbsp; 2000–2999: $0.15 / 2.45% &nbsp;|&nbsp; 3000+: $0.15 / 2.05%
                        </p>
                    </div>

                    {showHelpModal && (
                        <div className={`modal-overlay open ${animateHelpModal ? 'visible' : ''}`}>
                            <div className="modal-content">
                                <button onClick={() => setShowHelpModal(false)} className="close-button" aria-label="Close help">&times;</button>
                                <h2 className="text-2xl font-bold text-gray-800 mb-4">How This Tool Helps Your Hauler</h2>
                                <div className="text-gray-700 space-y-3">
                                    <p>This calculator is for haulers already using our payment processing who are considering the Cash Discount program.</p>
                                    <ol className="list-decimal list-inside pl-4 space-y-2">
                                        <li>ACH transactions only incur the base per-transaction fee.</li>
                                        <li>CC transactions get the base fee PLUS the additional $0.20 cash discount add-on.</li>
                                        <li>"Monthly Savings" shows the financial benefit based on your transaction mix.</li>
                                        <li>"Fees if All ACH" shows maximum potential savings if all payments were ACH.</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            );
        };

        const rootElement = document.getElementById('cash-discount-hauler-root');
        if (rootElement) {
            rootElement.classList.add('calculator-card');
            ReactDOM.createRoot(rootElement).render(<CashDiscountHaulerApp />);
        }
    </script>
    <?php
    return ob_get_clean();
}
