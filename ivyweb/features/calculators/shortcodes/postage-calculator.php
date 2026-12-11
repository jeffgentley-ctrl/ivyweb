<?php
/**
 * Shortcode: [ivy_postage_calculator]
 * Postage Savings Calculator
 * Calculates savings from switching customers to emailed bills.
 *
 * REMINDER: Update any posts/pages that used [wpcode id="11298"] to use [ivy_postage_calculator]
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_postage_calculator', 'ivyweb_postage_calculator_render' );

function ivyweb_postage_calculator_render() {
    ob_start();
    ?>
    <style>
        #postage-savings-calculator-container.calculator-card {
            font-family: sans-serif;
            background-color: #ffffff;
            border-radius: 1.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
            width: 100%;
            max-width: 600px;
            box-sizing: border-box;
            margin: 20px auto;
        }
        #postage-savings-calculator-container .section-header {
            font-size: 1.15rem;
            font-weight: 600;
            color: #4a5568;
            margin-top: 0.5rem;
            margin-bottom: 0.25rem;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 0.25rem;
        }
        #postage-savings-calculator-container .radio-group { display: flex; align-items: center; gap: 1rem; }
        #postage-savings-calculator-container .radio-option { display: flex; align-items: center; cursor: pointer; }
        #postage-savings-calculator-container .radio-option input[type="radio"] { margin-right: 0.5rem; }
        #postage-savings-calculator-container .radio-option label { font-weight: 500; color: #475569; cursor: pointer; }
        #postage-savings-calculator-container .input-group { margin-bottom: 1rem; }
        #postage-savings-calculator-container .input-group label {
            font-weight: 600; color: #334155; margin-bottom: 0.25rem; display: block;
        }
        #postage-savings-calculator-container .input-group input[type="number"],
        #postage-savings-calculator-container .input-group input[type="range"] {
            width: 100%; padding: 0.6rem 0.8rem; border: 1px solid #cbd5e1;
            border-radius: 0.75rem; font-size: 1rem; color: #334155;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        #postage-savings-calculator-container .input-group input[type="number"]:focus,
        #postage-savings-calculator-container .input-group input[type="range"]:focus {
            outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.3);
        }
        #postage-savings-calculator-container .results-section {
            background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.75rem;
            padding: 1.25rem; margin-top: 0.8rem; display: flex; flex-direction: column; gap: 0.6rem;
        }
        #postage-savings-calculator-container .results-section p { font-size: 1.05rem; color: #1e3a8a; font-weight: 500; }
        #postage-savings-calculator-container .results-section p span { font-weight: 700; color: #1d4ed8; }
        #postage-savings-calculator-container .cost-display-group { display: flex; flex-direction: column; gap: 0.4rem; }
        #postage-savings-calculator-container .cost-display-item {
            display: flex; align-items: center; justify-content: space-between;
        }
        #postage-savings-calculator-container .cost-label { font-weight: 500; color: #475569; }
        #postage-savings-calculator-container .cost-value {
            font-weight: 700; color: #334155; flex-shrink: 0; min-width: 60px; text-align: right;
        }
        #postage-savings-calculator-container .hidden { display: none; }
        #postage-savings-calculator-container .edit-costs-button {
            background-color: #3b82f6; color: #ffffff; padding: 0.5rem 1rem; border-radius: 0.4rem;
            font-size: 0.875rem; font-weight: 600; border: none; cursor: pointer;
            transition: background-color 0.2s; margin-top: 0.75rem; width: 100%;
        }
        #postage-savings-calculator-container .edit-costs-button:hover { background-color: #2563eb; }
        #postage-savings-calculator-container .range-value {
            font-weight: 500; color: #475569; text-align: right; min-width: 40px;
        }
        #postage-savings-calculator-container .flex { display: flex; }
        #postage-savings-calculator-container .items-center { align-items: center; }
        #postage-savings-calculator-container .justify-between { justify-content: space-between; }
        #postage-savings-calculator-container .gap-4 { gap: 1rem; }
        #postage-savings-calculator-container .mb-2 { margin-bottom: 0.5rem; }
        @media (min-width: 640px) {
            #postage-savings-calculator-container .sm-flex-row { flex-direction: row; }
            #postage-savings-calculator-container .sm-flex-row > * + * { margin-left: 1rem; }
        }
    </style>

    <div id="postage-savings-calculator-container" class="calculator-card">
        <h1 style="font-size:1.875rem;font-weight:700;text-align:center;color:#1f2937;margin-bottom:0;">
            Postage Savings Calculator
        </h1>
        <p style="text-align:center;color:#4b5563;font-size:0.875rem;margin-top:0.25rem;margin-bottom:1rem;">
            Average savings by switching to emailed bills
        </p>

        <div class="flex items-center gap-4 mb-2">
            <div class="section-header" style="border-bottom:none;margin:0;padding:0;">Billing Period:</div>
            <div class="radio-group">
                <div class="radio-option">
                    <input type="radio" id="ivypc-monthlyRadio" name="ivypc-billingPeriod" value="monthly" checked>
                    <label for="ivypc-monthlyRadio">Monthly</label>
                </div>
                <div class="radio-option">
                    <input type="radio" id="ivypc-quarterlyRadio" name="ivypc-billingPeriod" value="quarterly">
                    <label for="ivypc-quarterlyRadio">Quarterly</label>
                </div>
            </div>
        </div>

        <div class="section-header">Mail Volume <span id="ivypc-mailVolumePeriod">(Monthly)</span></div>
        <div class="flex sm-flex-row" style="flex-wrap:wrap;">
            <div class="input-group" style="flex:1;margin-bottom:1rem;margin-right:0.5rem;">
                <label for="ivypc-postcardsInput">Postcards:</label>
                <input type="number" id="ivypc-postcardsInput" value="0" min="0">
            </div>
            <div class="input-group" style="flex:1;margin-bottom:1rem;">
                <label for="ivypc-lettersInput">Letters:</label>
                <input type="number" id="ivypc-lettersInput" value="0" min="0">
            </div>
        </div>

        <div class="input-group">
            <div class="flex justify-between items-center mb-2">
                <label for="ivypc-conversionSlider" style="margin:0;">Expected Customer Conversion to Email Billing:</label>
                <div class="range-value" id="ivypc-conversionRateValue">50%</div>
            </div>
            <input type="range" id="ivypc-conversionSlider" min="0" max="100" value="50">
        </div>

        <div class="results-section">
            <p>Original Total Cost: <span id="ivypc-originalTotalCost">$0.00</span></p>
            <p><span id="ivypc-currentPeriodSavingsLabel">Monthly Savings:</span> <span id="ivypc-currentPeriodSavings">$0.00</span></p>
            <p>Annual Savings: <span id="ivypc-annualSavings">$0.00</span></p>
        </div>

        <div class="section-header">Average Cost Per Mailed Item</div>
        <div class="input-group">
            <div class="cost-display-group">
                <div class="cost-display-item">
                    <span class="cost-label">Postcard:</span>
                    <span id="ivypc-displayCostPerPostcard" class="cost-value">$0.67</span>
                    <input type="number" id="ivypc-costPerPostcard" value="0.67" min="0.01" step="0.01" class="cost-value hidden">
                </div>
                <div class="cost-display-item">
                    <span class="cost-label">Letter:</span>
                    <span id="ivypc-displayCostPerLetter" class="cost-value">$0.86</span>
                    <input type="number" id="ivypc-costPerLetter" value="0.86" min="0.01" step="0.01" class="cost-value hidden">
                </div>
            </div>
            <button id="ivypc-editCostsButton" class="edit-costs-button">Edit Costs</button>
        </div>
    </div>

    <script>
    (function() {
        const postcardsInput           = document.getElementById('ivypc-postcardsInput');
        const lettersInput             = document.getElementById('ivypc-lettersInput');
        const conversionSlider         = document.getElementById('ivypc-conversionSlider');
        const conversionRateValue      = document.getElementById('ivypc-conversionRateValue');
        const originalTotalCostSpan    = document.getElementById('ivypc-originalTotalCost');
        const currentPeriodSavingsSpan = document.getElementById('ivypc-currentPeriodSavings');
        const annualSavingsSpan        = document.getElementById('ivypc-annualSavings');
        const billingPeriodRadios      = document.querySelectorAll('input[name="ivypc-billingPeriod"]');
        const mailVolumePeriodSpan     = document.getElementById('ivypc-mailVolumePeriod');
        const currentPeriodLabel       = document.getElementById('ivypc-currentPeriodSavingsLabel');
        const editCostsButton          = document.getElementById('ivypc-editCostsButton');
        const displayCostPerPostcard   = document.getElementById('ivypc-displayCostPerPostcard');
        const costPerPostcardInput     = document.getElementById('ivypc-costPerPostcard');
        const displayCostPerLetter     = document.getElementById('ivypc-displayCostPerLetter');
        const costPerLetterInput       = document.getElementById('ivypc-costPerLetter');

        let editMode = false;

        function calculateSavings() {
            const postcards       = parseFloat(postcardsInput.value) || 0;
            const letters         = parseFloat(lettersInput.value) || 0;
            const conversionRate  = parseFloat(conversionSlider.value) / 100;
            const costPerPostcard = parseFloat(costPerPostcardInput.value) || 0.67;
            const costPerLetter   = parseFloat(costPerLetterInput.value) || 0.86;
            const billingPeriod   = document.querySelector('input[name="ivypc-billingPeriod"]:checked').value;
            const periodMultiplier = billingPeriod === 'monthly' ? 12 : 4;

            const originalTotalCost      = (postcards * costPerPostcard) + (letters * costPerLetter);
            const currentPeriodSavings   = (postcards * conversionRate * costPerPostcard) + (letters * conversionRate * costPerLetter);
            const annualSavings          = currentPeriodSavings * periodMultiplier;

            originalTotalCostSpan.textContent    = '$' + originalTotalCost.toFixed(2);
            currentPeriodSavingsSpan.textContent = '$' + currentPeriodSavings.toFixed(2);
            annualSavingsSpan.textContent        = '$' + annualSavings.toFixed(2);
        }

        function updateUI() {
            const billingPeriod = document.querySelector('input[name="ivypc-billingPeriod"]:checked').value;
            mailVolumePeriodSpan.textContent = '(' + (billingPeriod === 'monthly' ? 'Monthly' : 'Quarterly') + ')';
            currentPeriodLabel.textContent  = (billingPeriod === 'monthly' ? 'Monthly' : 'Quarterly') + ' Savings:';
        }

        function toggleEditMode() {
            editMode = !editMode;
            displayCostPerPostcard.classList.toggle('hidden', editMode);
            costPerPostcardInput.classList.toggle('hidden', !editMode);
            displayCostPerLetter.classList.toggle('hidden', editMode);
            costPerLetterInput.classList.toggle('hidden', !editMode);
            editCostsButton.textContent = editMode ? 'Done Editing' : 'Edit Costs';
            if (!editMode) {
                displayCostPerPostcard.textContent = '$' + (parseFloat(costPerPostcardInput.value) || 0).toFixed(2);
                displayCostPerLetter.textContent   = '$' + (parseFloat(costPerLetterInput.value) || 0).toFixed(2);
                calculateSavings();
            }
        }

        postcardsInput.addEventListener('input', calculateSavings);
        lettersInput.addEventListener('input', calculateSavings);
        conversionSlider.addEventListener('input', function(e) {
            conversionRateValue.textContent = e.target.value + '%';
            calculateSavings();
        });
        billingPeriodRadios.forEach(function(r) {
            r.addEventListener('change', function() { updateUI(); calculateSavings(); });
        });
        editCostsButton.addEventListener('click', toggleEditMode);
        costPerPostcardInput.addEventListener('input', calculateSavings);
        costPerLetterInput.addEventListener('input', calculateSavings);

        calculateSavings();
    })();
    </script>
    <?php
    return ob_get_clean();
}
