<?php
if (session_status() === PHP_SESSION_NONE) session_start();

$page_title = 'Request a Project';
require_once 'config.php';
require_once 'header.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_request'])) {
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $location = trim($_POST['location']);
    $project_name = trim($_POST['project_name']);
    $budget = floatval($_POST['budget'] ?? 0);
    $description = trim($_POST['description']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];

    $captcha_ok = ($_POST['captcha_verified'] ?? '') === '1';
    if (!$captcha_ok) {
        $error = "Please complete the security verification.";
    } elseif (empty($first_name) || empty($last_name) || empty($email) || empty($phone) || empty($location) || empty($project_name) || empty($description)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO project_requests (first_name, last_name, email, phone, location, project_name, budget, description, start_date, end_date, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");
            if ($stmt->execute([$first_name, $last_name, $email, $phone, $location, $project_name, $budget, $description, $start_date, $end_date])) {
                $success = "Your project request has been submitted successfully! We will review it and get back to you soon.";
                
                $admin_stmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
                $admins = $admin_stmt->fetchAll(PDO::FETCH_ASSOC);
                $notif_msg = "New project request from $first_name $last_name for: $project_name";
                foreach ($admins as $admin) {
                    $notif = $pdo->prepare("INSERT INTO notifications (user_id, type, title, message, link, created_at) VALUES (?, 'project', 'New Project Request', ?, 'project_requests.php', NOW())");
                    $notif->execute([$admin['id'], $notif_msg]);
                }
            } else {
                $error = "Failed to submit request. Please try again.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<section class="hero-section hero-section-sm">
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="max-w-3xl">
                <span class="hero-subtitle">Build Your Project</span>
                <h1 class="hero-title">Build Your Project</h1>
                <p class="hero-desc">Tell us about your project and we'll make it happen</p>
                <a href="#projectForm" class="btn-primary-custom pulse-glow">Start Your Project <i class="fas fa-arrow-right ml-2"></i></a>
            </div>
        </div>
    </div>
</section>

<section class="py-20 lg:py-28">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <?php if($success): ?>
        <div class="bg-green-50 border border-green-200 rounded-2xl p-8 text-center">
            <i class="fas fa-check-circle text-green-500 text-5xl mb-4"></i>
            <h3 class="text-2xl font-bold text-gray-800 mb-2">Thank You!</h3>
            <p class="text-gray-600"><?php echo htmlspecialchars($success); ?></p>
        </div>
        <?php elseif($error): ?>
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
            <p class="text-red-700"><?php echo htmlspecialchars($error); ?></p>
        </div>
        <?php endif; ?>

        <?php if(!$success): ?>
        <div class="bg-white rounded-2xl p-8 shadow-md border border-gray-100 zoom-in">
            <form method="POST" id="projectForm">
                <div class="grid sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="text-sm font-medium text-gray-700 mb-1 block">First Name *</label>
                        <input type="text" name="first_name" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm">
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Last Name *</label>
                        <input type="text" name="last_name" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm">
                    </div>
                </div>
                <div class="grid sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Email *</label>
                        <input type="email" name="email" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm">
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Phone Number *</label>
                        <input type="tel" name="phone" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm">
                    </div>
                </div>
                <div class="mb-4">
                    <label class="text-sm font-medium text-gray-700 mb-1 block">Project Location *</label>
                    <input type="text" name="location" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="e.g., Kigali, Rwanda">
                </div>
                <div class="mb-4">
                    <label class="text-sm font-medium text-gray-700 mb-1 block">Project Name *</label>
                    <input type="text" name="project_name" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm">
                </div>
                <div class="grid sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Project Budget (RWF)</label>
                        <input type="number" name="budget" min="0" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="e.g., 50000000">
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Start Date</label>
                        <input type="date" name="start_date" id="start_date" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm">
                    </div>
                </div>
                <div class="grid sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="text-sm font-medium text-gray-700 mb-1 block">End Date</label>
                        <input type="date" name="end_date" id="end_date" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm">
                    </div>
                </div>
                <div class="mb-6">
                    <label class="text-sm font-medium text-gray-700 mb-1 block">Description of Project *</label>
                    <textarea name="description" rows="5" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Describe your project in detail..."></textarea>
                </div>

                <!-- Hidden captcha verification field -->
                <input type="hidden" name="captcha_verified" id="captcha_verified" value="0">

                <div class="mb-6 p-4 bg-gray-50 rounded-xl border border-gray-200">
                    <div class="flex items-start gap-3">
                        <input type="checkbox" id="not_robot" class="mt-1 w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500" disabled>
                        <label for="not_robot" class="text-sm font-medium text-gray-500 cursor-not-allowed select-none" id="robot_label">Please complete the form fields first</label>
                    </div>
                </div>

                <button type="submit" name="submit_request" class="btn-primary-custom w-full text-center text-base">
                    Submit Request <i class="fas fa-paper-plane ml-2"></i>
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- CAPTCHA Modal (Instagram-style) -->
<div id="captchaModal" class="fixed inset-0 bg-black/60 flex items-center justify-center hidden z-50">
    <div class="bg-white rounded-2xl p-5 max-w-md w-full mx-3 shadow-2xl">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-base font-bold text-gray-800">Security Verification</h3>
            <button onclick="closeCaptcha()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <p class="text-sm text-gray-500 mb-3" id="captchaQuestion">Select all boxes that contain a vehicle</p>
        <div class="grid grid-cols-3 gap-2 mb-3" id="captchaGrid"></div>
        <p id="captchaError" class="text-red-600 text-xs mb-2 hidden"></p>
        <div class="flex gap-2">
            <button onclick="closeCaptcha()" class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium py-2.5 px-4 rounded-xl transition text-sm">Cancel</button>
            <button onclick="verifyCaptcha()" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 px-4 rounded-xl transition text-sm">
                Verify <i class="fas fa-shield-alt ml-1"></i>
            </button>
        </div>
    </div>
</div>

<style>
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    20%, 60% { transform: translateX(-6px); }
    40%, 80% { transform: translateX(6px); }
}
.shake { animation: shake 0.35s ease-in-out; }
.captcha-card {
    aspect-ratio: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    border: 2px solid #e5e7eb;
    cursor: pointer;
    font-size: 0.75rem;
    font-weight: 500;
    color: #374151;
    user-select: none;
    transition: all 0.15s;
    padding: 4px;
    text-align: center;
    background: #fafafa;
}
.captcha-card:hover { border-color: #93c5fd; }
.captcha-card .emoji { font-size: 1.6rem; margin-bottom: 2px; }
.captcha-card.selected {
    border-color: #2563eb;
    background: #dbeafe;
    box-shadow: 0 0 0 1px #2563eb;
    position: relative;
}
.captcha-card.selected::after {
    content: '✓';
    position: absolute;
    top: 3px;
    right: 5px;
    font-size: 0.7rem;
    font-weight: 700;
    color: #2563eb;
}
</style>

<script>
const challenges = [
    { question: 'Select all boxes with a vehicle', targets: ['Car', 'Bicycle'], allItems: [
        { label: 'Car', emoji: '🚗' }, { label: 'Bicycle', emoji: '🚲' },
        { label: 'Banana', emoji: '🍌' }, { label: 'Student', emoji: '🧑‍🎓' },
        { label: 'Cloud', emoji: '☁️' }, { label: 'Chair', emoji: '🪑' },
        { label: 'Dog', emoji: '🐕' }, { label: 'Phone', emoji: '📱' }, { label: 'Book', emoji: '📖' }
    ]},
    { question: 'Select all boxes with a fruit', targets: ['Banana', 'Apple'], allItems: [
        { label: 'Banana', emoji: '🍌' }, { label: 'Apple', emoji: '🍎' },
        { label: 'Hammer', emoji: '🔨' }, { label: 'Student', emoji: '🧑‍🎓' },
        { label: 'Shoe', emoji: '👟' }, { label: 'Cloud', emoji: '☁️' },
        { label: 'Car', emoji: '🚗' }, { label: 'Tree', emoji: '🌳' }, { label: 'Cup', emoji: '☕' }
    ]},
    { question: 'Select all boxes with an animal', targets: ['Dog', 'Cat'], allItems: [
        { label: 'Dog', emoji: '🐕' }, { label: 'Cat', emoji: '🐱' },
        { label: 'House', emoji: '🏠' }, { label: 'Student', emoji: '🧑‍🎓' },
        { label: 'Phone', emoji: '📱' }, { label: 'Bicycle', emoji: '🚲' },
        { label: 'Table', emoji: '🪑' }, { label: 'River', emoji: '🌊' }, { label: 'Book', emoji: '📖' }
    ]},
    { question: 'Select all boxes with a tool', targets: ['Hammer', 'Wrench'], allItems: [
        { label: 'Hammer', emoji: '🔨' }, { label: 'Wrench', emoji: '🔧' },
        { label: 'Apple', emoji: '🍎' }, { label: 'Student', emoji: '🧑‍🎓' },
        { label: 'Table', emoji: '🪑' }, { label: 'Cloud', emoji: '☁️' },
        { label: 'Dog', emoji: '🐕' }, { label: 'Shoe', emoji: '👟' }, { label: 'Cup', emoji: '☕' }
    ]},
    { question: 'Select all boxes with a car brand', targets: ['Toyota', 'BMW'], allItems: [
        { label: 'Toyota', emoji: '🚗' }, { label: 'BMW', emoji: '🏎️' },
        { label: 'Apple', emoji: '🍎' }, { label: 'Student', emoji: '🧑‍🎓' },
        { label: 'Nike', emoji: '✅' }, { label: 'Coca-Cola', emoji: '🥤' },
        { label: 'House', emoji: '🏠' }, { label: 'Bicycle', emoji: '🚲' }, { label: 'Book', emoji: '📖' }
    ]},
    { question: 'Select all boxes with a building', targets: ['House', 'School'], allItems: [
        { label: 'House', emoji: '🏠' }, { label: 'School', emoji: '🏫' },
        { label: 'Dog', emoji: '🐕' }, { label: 'Student', emoji: '🧑‍🎓' },
        { label: 'River', emoji: '🌊' }, { label: 'Apple', emoji: '🍎' },
        { label: 'Car', emoji: '🚗' }, { label: 'Cloud', emoji: '☁️' }, { label: 'Chair', emoji: '🪑' }
    ]},
    { question: 'Select all boxes with a drink', targets: ['Coca-Cola', 'Cup'], allItems: [
        { label: 'Coca-Cola', emoji: '🥤' }, { label: 'Cup', emoji: '☕' },
        { label: 'Shoe', emoji: '👟' }, { label: 'Student', emoji: '🧑‍🎓' },
        { label: 'Cloud', emoji: '☁️' }, { label: 'Table', emoji: '🪑' },
        { label: 'Bicycle', emoji: '🚲' }, { label: 'Phone', emoji: '📱' }, { label: 'Book', emoji: '📖' }
    ]},
    { question: 'Select all boxes with a person', targets: ['Student', 'Doctor'], allItems: [
        { label: 'Student', emoji: '🧑‍🎓' }, { label: 'Doctor', emoji: '👨‍⚕️' },
        { label: 'Car', emoji: '🚗' }, { label: 'Tree', emoji: '🌳' },
        { label: 'Apple', emoji: '🍎' }, { label: 'Dog', emoji: '🐕' },
        { label: 'Phone', emoji: '📱' }, { label: 'Hammer', emoji: '🔨' }, { label: 'Cloud', emoji: '☁️' }
    ]},
];

let currentChallenge = null;
let attempts = 0;

function shuffleArray(arr) {
    for (let i = arr.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [arr[i], arr[j]] = [arr[j], arr[i]];
    }
    return arr;
}

function loadChallenge() {
    currentChallenge = challenges[Math.floor(Math.random() * challenges.length)];
    const shuffled = shuffleArray([...currentChallenge.allItems]);

    document.getElementById('captchaQuestion').textContent = currentChallenge.question;

    const grid = document.getElementById('captchaGrid');
    grid.innerHTML = '';
    shuffled.forEach(item => {
        const card = document.createElement('div');
        card.className = 'captcha-card';
        card.innerHTML = `<div class="emoji">${item.emoji}</div><div>${item.label}</div>`;
        card.dataset.label = item.label;
        card.addEventListener('click', function() {
            this.classList.toggle('selected');
        });
        grid.appendChild(card);
    });

    document.getElementById('captchaError').classList.add('hidden');
    attempts = 0;
}

function verifyCaptcha() {
    const selected = document.querySelectorAll('#captchaGrid .captcha-card.selected');
    const selectedLabels = new Set();
    selected.forEach(card => selectedLabels.add(card.dataset.label));

    const targetSet = new Set(currentChallenge.targets);
    let correct = true;
    let selectedAllTargets = true;

    for (const label of targetSet) {
        if (!selectedLabels.has(label)) {
            selectedAllTargets = false;
            correct = false;
            break;
        }
    }
    for (const label of selectedLabels) {
        if (!targetSet.has(label)) {
            correct = false;
            break;
        }
    }

    if (correct) {
        document.getElementById('captchaModal').classList.add('hidden');
        document.getElementById('not_robot').checked = true;
        document.getElementById('not_robot').disabled = false;
        document.getElementById('robot_label').textContent = 'I am not a robot';
        document.getElementById('robot_label').className = 'text-sm font-medium text-gray-700 cursor-pointer select-none';
        document.getElementById('captcha_verified').value = '1';
    } else {
        attempts++;
        const err = document.getElementById('captchaError');
        if (selected.size === 0) {
            err.textContent = 'Please click on the matching boxes first.';
        } else if (!selectedAllTargets) {
            err.textContent = 'Not all correct boxes are selected. Try again!';
        } else {
            err.textContent = 'Some selections are incorrect. Try again!';
        }
        err.classList.remove('hidden');
        err.classList.remove('shake');
        void err.offsetWidth;
        err.classList.add('shake');
        setTimeout(() => err.classList.remove('shake'), 400);
        if (attempts >= 2) {
            err.textContent = 'Wrong. Loading a new challenge...';
            attempts = 0;
            setTimeout(loadChallenge, 1000);
        }
    }
}

function closeCaptcha() {
    document.getElementById('captchaModal').classList.add('hidden');
}

document.getElementById('projectForm').addEventListener('submit', function(e) {
    if (document.getElementById('captcha_verified').value !== '1') {
        e.preventDefault();
        loadChallenge();
        document.getElementById('captchaModal').classList.remove('hidden');
    }
});

document.getElementById('not_robot').addEventListener('click', function(e) {
    if (!this.checked && document.getElementById('captcha_verified').value !== '1') {
        e.preventDefault();
        loadChallenge();
        document.getElementById('captchaModal').classList.remove('hidden');
    }
});

document.getElementById('captchaModal').addEventListener('click', function(e) {
    if (e.target === this) closeCaptcha();
});

document.getElementById('not_robot').disabled = false;
document.getElementById('robot_label').textContent = 'I am not a robot';
document.getElementById('robot_label').className = 'text-sm font-medium text-gray-700 cursor-pointer select-none';

// Date logic: min today for start, auto 30 days for end
const today = new Date();
const yyyy = today.getFullYear();
const mm = String(today.getMonth() + 1).padStart(2, '0');
const dd = String(today.getDate()).padStart(2, '0');
const todayStr = yyyy + '-' + mm + '-' + dd;

const startInput = document.getElementById('start_date');
const endInput = document.getElementById('end_date');

startInput.setAttribute('min', todayStr);

startInput.addEventListener('change', function() {
    if (this.value) {
        const start = new Date(this.value);
        const end = new Date(start);
        end.setDate(end.getDate() + 30);
        const eyyyy = end.getFullYear();
        const emm = String(end.getMonth() + 1).padStart(2, '0');
        const edd = String(end.getDate()).padStart(2, '0');
        endInput.value = eyyyy + '-' + emm + '-' + edd;
        endInput.setAttribute('min', endInput.value);
    }
});
</script>

<?php require_once 'footer.php'; ?>
