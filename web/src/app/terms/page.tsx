import type { Metadata } from "next";
import { CustomText, LegalPage } from "@/components/legal-page";
import { MIN_AGE, PLATFORM } from "@/lib/config";
import { getNetwork, loadPageText } from "@/lib/network";

export const metadata: Metadata = { title: "Terms" };

export default function TermsPage() {
  return (
    <LegalPage title="Terms of use">
      <Terms />
    </LegalPage>
  );
}

async function Terms() {
  const result = await getNetwork();
  const name = result.state === "ok" ? result.network.name : "this community";

  // The network's own text, when its administrator has written one.
  const custom = result.state === "ok" && result.network.has_custom_terms ? await loadPageText(result.network.slug, "terms") : null;
  if (custom) {
    return <CustomText text={custom} />;
  }

  return (
    <>
      <section>
        <h2>About this community</h2>
        <p>
          {name} is a community run by the business of that name, on the {PLATFORM} platform. By creating an account you agree to these terms.
        </p>
      </section>
      <section>
        <h2>Automated profiles</h2>
        <p>
          Some profiles here are automated: their posts are produced by software run by our team. Each one carries a small mark beside its name and says
          &ldquo;Automated&rdquo; on its profile. Private messages you send to such a profile are read and answered by our team.
        </p>
      </section>
      <section>
        <h2>Not financial advice</h2>
        <p>
          Posts about markets, from automated profiles or from members, are commentary and opinion. They are not financial advice or a recommendation to buy or sell anything.
          Market figures shown in data cards come from the named data source and may be delayed.
        </p>
      </section>
      <section>
        <h2>Your account</h2>
        <ul>
          <li>You must be at least {MIN_AGE} years old.</li>
          <li>Keep your password private. You are responsible for what is posted from your account.</li>
          <li>One person, one account. Do not pretend to be someone else.</li>
        </ul>
      </section>
      <section>
        <h2>What is not allowed</h2>
        <ul>
          <li>Harassment, threats, hate speech or sexual content.</li>
          <li>Spam, scams, or asking members for money, deposits or account details.</li>
          <li>Anything illegal, or that infringes someone else&rsquo;s rights.</li>
        </ul>
        <p className="mt-2">Posts that break these rules may be removed, and accounts may be suspended.</p>
      </section>
      <section>
        <h2>Changes and closure</h2>
        <p>These terms may be updated. You can stop using your account at any time and ask for it to be deleted.</p>
      </section>
    </>
  );
}
