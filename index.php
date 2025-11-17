<?php
declare(strict_types=1);
session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$jsonFile = __DIR__ . DIRECTORY_SEPARATOR . 'data_sekolah.json';
$jsonData = file_get_contents($jsonFile);
if ($jsonData === false) {
    http_response_code(500);
    die('Gagal membaca data sekolah.');
}
$schools = json_decode($jsonData, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(500);
    die('Format data sekolah tidak valid.');
}

// Kelompokkan sekolah berdasarkan nama untuk memastikan hanya satu PDF per sekolah.
$groupedData = [];
foreach ($schools as $entry) {
    $schoolName = $entry['sekolah'];
    if (!isset($groupedData[$schoolName])) {
        $groupedData[$schoolName] = [
            'pdf_file' => $entry['pdf_file'],
            'pendamping' => [],
        ];
    }

    foreach ($entry['pendamping'] as $pendampingNama) {
        $groupedData[$schoolName]['pendamping'][] = $pendampingNama;
    }
}
ksort($groupedData, SORT_NATURAL | SORT_FLAG_CASE);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Peserta Bebras Challenge 2025</title>
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<h1>Daftar Peserta Bebras Challenge 2025</h1>

<div class="school-list">
    <?php foreach ($groupedData as $schoolName => $info): ?>
        <div class="school-item">
            <h3><?php echo htmlspecialchars($schoolName, ENT_QUOTES, 'UTF-8'); ?></h3>
            <ul class="pendamping-list">
                <?php foreach ($info['pendamping'] as $pendampingNama): ?>
                    <li>
                        <strong>Pendamping:</strong>
                        <?php echo htmlspecialchars($pendampingNama, ENT_QUOTES, 'UTF-8'); ?>
                        <button
                            class="download-btn"
                            data-school="<?php echo htmlspecialchars($schoolName, ENT_QUOTES, 'UTF-8'); ?>"
                            data-pendamping="<?php echo htmlspecialchars($pendampingNama, ENT_QUOTES, 'UTF-8'); ?>">
                            Download PDF
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</div>

<!-- The Modal -->
<div id="myModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3>Verifikasi Unduhan</h3>
        <p id="modal-pendamping-name"></p>
        <p>Masukkan 4 digit terakhir nomor telepon pendamping untuk mengunduh PDF.</p>
        <form id="verificationForm">
            <input type="hidden" id="schoolInput" name="school">
            <input type="hidden" id="pendampingInput" name="pendamping">
            <label for="verificationCode">Kode Verifikasi (4 Digit):</label>
            <input type="text" id="verificationCode" name="code_input" placeholder="XXXX" maxlength="4" required>
            <div id="errorMessage" class="error-message"></div>
            <button type="submit">Verifikasi dan Unduh</button>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById("myModal");
    const csrfTokenMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfTokenMeta ? csrfTokenMeta.getAttribute('content') : '';

    function openModal(schoolName, pendampingName) {
        document.getElementById("schoolInput").value = schoolName;
        document.getElementById("pendampingInput").value = pendampingName;
        document.getElementById("modal-pendamping-name").textContent = "Pendamping: " + pendampingName;
        document.getElementById("verificationCode").value = "";
        document.getElementById("errorMessage").textContent = "";
        modal.style.display = "block";
    }

    document.querySelectorAll('.download-btn').forEach(button => {
        button.addEventListener('click', () => {
            const { school, pendamping } = button.dataset;
            openModal(school || '', pendamping || '');
        });
    });

    function closeModal() {
        modal.style.display = "none";
    }

    // When the user clicks anywhere outside of the modal, close it
    window.onclick = function(event) {
        if (event.target == modal) {
            closeModal();
        }
    }

    // Handle form submission (Client-Side Verification) - Updated for forced download
    document.getElementById("verificationForm").addEventListener("submit", function(event) {
        event.preventDefault(); // Prevent default form submission

        const inputCode = document.getElementById("verificationCode").value.trim();
        const schoolName = document.getElementById("schoolInput").value;
        const pendampingName = document.getElementById("pendampingInput").value;
        const errorMessageDiv = document.getElementById("errorMessage");

        // Clear previous error
        errorMessageDiv.textContent = "";

        if (inputCode.length !== 4 || isNaN(inputCode)) {
            errorMessageDiv.textContent = "Kode harus berupa 4 digit angka.";
            return;
        }

        fetch('verify.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                school: schoolName,
                pendamping: pendampingName,
                code: inputCode
            })
        })
        .then(response => response.json())
        .then(result => {
            if (!result.success) {
                throw new Error(result.message || 'Kode verifikasi salah.');
            }

            const token = result.token;
            const iframe = document.createElement('iframe');
            iframe.style.display = 'none';
            iframe.src = `download.php?token=${encodeURIComponent(token)}`;
            document.body.appendChild(iframe);
            setTimeout(() => {
                if (iframe.parentNode) {
                    iframe.parentNode.removeChild(iframe);
                }
            }, 60000);

            closeModal();
        })
        .catch(error => {
            console.error('Error saat memverifikasi:', error);
            errorMessageDiv.textContent = error.message || 'Gagal memverifikasi kode.';
        });

    });
</script>

</body>
</html>