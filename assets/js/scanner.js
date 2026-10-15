// Wait for DOM and all dependencies to load
document.addEventListener('DOMContentLoaded', function() {
    console.log("Pharmacist Dashboard JS loaded");
    
    // Scanner variables
    let html5QrCode = null;
    let scannerActive = false;

    // Initialize scanner only if elements exist
    const startBtn = document.getElementById('start-scanner');
    if (startBtn) {
        startBtn.addEventListener('click', initScanner);
    }

    function initScanner() {
        console.log("Initializing scanner...");
        const scannerContainer = document.getElementById('scanner-container');
        const resultElement = document.getElementById('scanner-result');
        
        if (!scannerContainer || !resultElement) {
            console.error("Scanner elements not found");
            return;
        }

        scannerContainer.style.display = 'block';
        resultElement.innerText = "Initializing scanner...";
        
        // Initialize QR Scanner
        html5QrCode = new Html5Qrcode("reader");
        
        Html5Qrcode.getCameras().then(cameras => {
            if (cameras && cameras.length) {
                const cameraId = cameras[0].id;
                
                html5QrCode.start(
                    cameraId,
                    {
                        fps: 10,
                        qrbox: { width: 250, height: 250 }
                    },
                    (decodedText) => {
                        handleDetectedCode(decodedText);
                    },
                    (errorMessage) => {
                        if (!errorMessage.includes("QR code parse error")) {
                            console.error(errorMessage);
                            resultElement.innerText = `Error: ${errorMessage}`;
                        }
                    }
                ).then(() => {
                    scannerActive = true;
                    resultElement.innerText = "Scanner ready. Point camera at QR code.";
                }).catch(err => {
                    console.error("Scanner start failed:", err);
                    resultElement.innerText = `Error: ${err.message}`;
                });
            } else {
                resultElement.innerText = "No camera found.";
            }
        }).catch(err => {
            console.error("Camera access error:", err);
            resultElement.innerText = "Cannot access camera.";
        });
    }

    // Stop scanner function
    window.stopScanner = function() {
        if (html5QrCode && scannerActive) {
            html5QrCode.stop().then(() => {
                scannerActive = false;
                document.getElementById('scanner-container').style.display = 'none';
            }).catch(err => {
                console.error("Error stopping scanner:", err);
            });
        }
    };

    // Handle detected codes
    function handleDetectedCode(code) {
        console.log("Detected code:", code);
        const resultElement = document.getElementById('scanner-result');
        resultElement.innerHTML = `<span class="text-success">Detected: ${code}</span>`;
        
        // Auto-stop after detection
        setTimeout(() => {
            stopScanner();
            window.location.href = `?barcode=${encodeURIComponent(code)}`;
        }, 1000);
    }

    // Clean up on page leave
    window.addEventListener('beforeunload', stopScanner);
});