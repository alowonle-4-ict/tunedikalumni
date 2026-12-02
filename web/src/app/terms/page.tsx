import { getSetting } from "@/lib/settings";

export const metadata = { title: "Terms & Conditions" };

export default async function TermsPage() {
  const siteName = await getSetting("site_name", "TUNEDIK Alumni");
  const email = await getSetting("site_email", "admin@tunedik.org");
  const today = new Date().toLocaleDateString("en-GB", { day: "2-digit", month: "long", year: "numeric" });
  return (
    <>
    <section className="py-4 bg-light border-bottom">
      <div className="container">
        <h2 className="fw-bold mb-0">Terms &amp; Conditions</h2>
        <p className="text-muted small mb-0">Last updated: {today}</p>
      </div>
    </section>
    
    <section className="py-5">
      <div className="container" style={{ maxWidth: 800 }}>
        <div className="card shadow-sm p-4 p-md-5">
    
          <h5 className="fw-bold">1. Acceptance of Terms</h5>
          <p>By registering on the {siteName} platform, you agree to be bound by these Terms & Conditions and our Privacy Policy. If you do not agree, please do not register.</p>
    
          <h5 className="fw-bold mt-4">2. Membership</h5>
          <p>Membership is open to all verified alumni of the institution. Membership fees are non-refundable. The Association reserves the right to approve or reject any membership application.</p>
    
          <h5 className="fw-bold mt-4">3. User Responsibilities</h5>
          <ul>
            <li>Provide accurate and truthful information during registration.</li>
            <li>Keep your account credentials confidential and do not share them.</li>
            <li>Report any unauthorized access to your account immediately.</li>
            <li>Use the platform in a respectful and lawful manner.</li>
          </ul>
    
          <h5 className="fw-bold mt-4">4. Prohibited Conduct</h5>
          <p>You may not use this platform to:</p>
          <ul>
            <li>Harass, abuse, or harm other members.</li>
            <li>Post false, misleading, or defamatory content.</li>
            <li>Engage in fraud, spam, or unauthorized commercial activity.</li>
            <li>Attempt to gain unauthorized access to system resources.</li>
          </ul>
    
          <h5 className="fw-bold mt-4">5. Payment Terms</h5>
          <p>Membership fees must be paid annually to maintain active status. All payments are final and non-refundable unless otherwise stated by the Association.</p>
    
          <h5 className="fw-bold mt-4">6. Termination</h5>
          <p>The Association reserves the right to suspend or terminate any account that violates these terms, without prior notice.</p>
    
          <hr id="privacy" className="my-4" />
          <h4 className="fw-bold">Privacy Policy</h4>
    
          <h5 className="fw-bold mt-3">1. Data We Collect</h5>
          <p>We collect personal information including your name, email address, phone number, location, and academic history to manage your membership.</p>
    
          <h5 className="fw-bold mt-3">2. How We Use Your Data</h5>
          <ul>
            <li>To verify and activate your membership.</li>
            <li>To communicate important announcements and notifications.</li>
            <li>To generate your membership ID and maintain records.</li>
          </ul>
    
          <h5 className="fw-bold mt-3">3. Data Sharing</h5>
          <p>We do not sell or share your personal data with third parties except as required by law or with your explicit consent.</p>
    
          <h5 className="fw-bold mt-3">4. Data Security</h5>
          <p>We implement industry-standard security measures including password hashing (bcrypt), session security, and CSRF protection to protect your data.</p>
    
          <h5 className="fw-bold mt-3">5. NDPR Compliance</h5>
          <p>This platform complies with the Nigeria Data Protection Regulation (NDPR). You have the right to access, correct, or request deletion of your personal data by contacting the administrator.</p>
    
          <h5 className="fw-bold mt-3">6. Contact</h5>
          <p>For questions about these terms or your data, contact us at
            <a href={`mailto:${email}`}>
              {email}
            </a>.
          </p>
    
        </div>
      </div>
    </section>
    </>
  );
}
