package uz.socialmvp.app.ui.jobs

import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.view.inputmethod.EditorInfo
import android.widget.ArrayAdapter
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Spinner
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.google.android.material.switchmaterial.SwitchMaterial
import kotlinx.coroutines.launch
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.JobActionRequest
import uz.socialmvp.app.data.model.JobListingDto
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityJobsBinding
import uz.socialmvp.app.databinding.ItemFeatureCardBinding
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.util.UploadHelper

class JobsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityJobsBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: JobsAdapter

    private var activeType = "all" // all | vacancy | freelance | my
    private var pickedCvUri: Uri? = null
    private var cvLbl: TextView? = null

    private val cvPicker = registerForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        if (uri != null) {
            pickedCvUri = uri
            cvLbl?.text = "📄 ${UploadHelper.queryDisplayName(this, uri)}"
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityJobsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener { finish() }
        binding.btnCreateJob.setOnClickListener { showCreateJobDialog() }

        adapter = JobsAdapter { job -> showJobSheet(job) }
        binding.rvJobs.layoutManager = LinearLayoutManager(this)
        binding.rvJobs.adapter = adapter

        binding.swipeJobs.setOnRefreshListener { loadJobs() }
        binding.btnJobSearch.setOnClickListener { loadJobs() }
        binding.etJobSearch.setOnEditorActionListener { _, actionId, _ ->
            if (actionId == EditorInfo.IME_ACTION_SEARCH) {
                loadJobs()
                true
            } else false
        }

        binding.tabJobAll.setOnClickListener { selectType("all") }
        binding.tabJobVacancy.setOnClickListener { selectType("vacancy") }
        binding.tabJobFreelance.setOnClickListener { selectType("freelance") }
        binding.tabJobMy.setOnClickListener { selectType("my") }

        updateTabsUi()
        loadJobs()
    }

    private fun selectType(type: String) {
        activeType = type
        updateTabsUi()
        loadJobs()
    }

    private fun updateTabsUi() {
        val white = 0xFFFFFFFF.toInt()
        val normal = ContextCompat.getColor(this, R.color.text_primary)
        listOf(
            binding.tabJobAll to "all",
            binding.tabJobVacancy to "vacancy",
            binding.tabJobFreelance to "freelance",
            binding.tabJobMy to "my"
        ).forEach { (tv, code) ->
            val on = activeType == code
            tv.setBackgroundResource(if (on) R.drawable.bg_pill_blue else R.drawable.bg_chip_soft)
            tv.setTextColor(if (on) white else normal)
        }
    }

    private fun loadJobs() {
        if (!binding.swipeJobs.isRefreshing) binding.progressJobs.visibility = View.VISIBLE
        val q = binding.etJobSearch.text?.toString()?.trim().orEmpty()
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getJobs(type = activeType, q = q)
                adapter.submit(res.jobs)
                binding.tvJobsEmpty.visibility = if (res.jobs.isEmpty()) View.VISIBLE else View.GONE
            }.onFailure {
                Toast.makeText(this@JobsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
            binding.progressJobs.visibility = View.GONE
            binding.swipeJobs.isRefreshing = false
        }
    }

    private fun showJobSheet(job: JobListingDto) {
        val actions = mutableListOf<SheetAction>()
        if (!job.isMine && job.status == "open" && !job.hasApplied) {
            actions.add(SheetAction("📨", "Ariza topshirish", "Izoh, portfolio yoki CV biriktirish") {
                showApplyJobDialog(job)
            })
        } else if (job.hasApplied) {
            actions.add(SheetAction("📌", "Ariza yuborilgan", "Holat: ${job.myAppStatus ?: "pending"}") {})
        }
        if (job.isMine) {
            actions.add(SheetAction("📥", "Arizalarni ko'rish (${job.applicationsCount})") {
                showApplicationsDialog(job)
            })
            if (job.status == "open") {
                actions.add(SheetAction("🔒", "E'lonni yopish", isDestructive = true) {
                    closeJob(job.id)
                })
            }
        }
        showModernBottomSheet(job.title, "${job.companyName.ifBlank { "@${job.authorUsername}" }} • ${job.budgetText}", actions)
    }

    private fun showApplyJobDialog(job: JobListingDto) {
        pickedCvUri = null
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 24, 44, 8)
        }
        val etNote = EditText(this).apply { hint = "Qisqa murojaat matni (tajriba va ko'nikmalar)" }
        val etUrl = EditText(this).apply { hint = "Portfolio / GitHub havola (https://..., ixtiyoriy)" }
        val tvCv = TextView(this).apply {
            text = "📄 CV fayl tanlanmagan (ixtiyoriy)"
            textSize = 12.5f
            setPadding(0, 10, 0, 4)
        }
        cvLbl = tvCv
        val btnCv = Button(this).apply {
            text = "CV / Rezyume yuklash"
            setOnClickListener { cvPicker.launch(arrayOf("*/*")) }
        }
        listOf(etNote, etUrl, tvCv, btnCv).forEach { box.addView(it) }

        AlertDialog.Builder(this)
            .setTitle("📨 ${job.title}")
            .setView(box)
            .setPositiveButton("Yuborish") { _, _ ->
                val note = etNote.text.toString().trim()
                val pUrl = etUrl.text.toString().trim()
                if (note.length < 3) {
                    Toast.makeText(this, "Kamida 3 belgi kiriting", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                val cvTemp = pickedCvUri?.let { UploadHelper.copyUriToCacheFile(this, it, "job_cv", 15L * 1024L * 1024L) }
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    try {
                        val res = api.applyJob(
                            subAction = UploadHelper.textPart("apply"),
                            jobId = UploadHelper.textPart(job.id.toString()),
                            coverNote = UploadHelper.textPart(note),
                            portfolioUrl = pUrl.takeIf { it.isNotEmpty() }?.let { UploadHelper.textPart(it) },
                            cv = cvTemp?.let { UploadHelper.filePart("cv", it.first, it.second) }
                        )
                        Toast.makeText(this@JobsActivity, res.message ?: "Ariza yuborildi!", Toast.LENGTH_SHORT).show()
                        loadJobs()
                    } catch (e: Exception) {
                        Toast.makeText(this@JobsActivity, RetrofitClient.parseError(e), Toast.LENGTH_LONG).show()
                    } finally {
                        cvTemp?.first?.delete()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showApplicationsDialog(job: JobListingDto) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getJobs(type = "my", jobId = job.id)
                if (res.applications.isEmpty()) {
                    Toast.makeText(this@JobsActivity, "Hali arizalar tushmagan", Toast.LENGTH_SHORT).show()
                    return@launch
                }
                val labels = res.applications.map { a ->
                    "@${a.applicantUsername} [${a.status}]\n${a.coverNote.take(80)}"
                }.toTypedArray()
                AlertDialog.Builder(this@JobsActivity)
                    .setTitle("📥 Arizalar (${res.applications.size})")
                    .setItems(labels) { _, idx ->
                        val app = res.applications[idx]
                        val sheet = mutableListOf<SheetAction>(
                            SheetAction("✅", "Tanlash (Shortlist)") { updateAppStatus(app.id, "shortlisted") },
                            SheetAction("❌", "Rad etish", isDestructive = true) { updateAppStatus(app.id, "rejected") }
                        )
                        if (!app.portfolioUrl.isNullOrBlank()) {
                            sheet.add(SheetAction("🔗", "Portfolioni ochish", app.portfolioUrl) {
                                runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(app.portfolioUrl))) }
                            })
                        }
                        if (!app.cvPath.isNullOrBlank()) {
                            val cvUrl = RetrofitClient.resolveUrl(app.cvPath, tokenManager)
                            sheet.add(SheetAction("📄", "CV faylni ochish", app.cvName ?: "Yuklab olish") {
                                runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(cvUrl))) }
                            })
                        }
                        showModernBottomSheet("@${app.applicantUsername}", app.coverNote, sheet)
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@JobsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun updateAppStatus(appId: Int, status: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.jobAction(JobActionRequest(subAction = "update_application", applicationId = appId, status = status))
                Toast.makeText(this@JobsActivity, res.message ?: "Yangilandi", Toast.LENGTH_SHORT).show()
                loadJobs()
            }.onFailure {
                Toast.makeText(this@JobsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun closeJob(jobId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.jobAction(JobActionRequest(subAction = "close", jobId = jobId))
                Toast.makeText(this@JobsActivity, res.message ?: "Yopildi", Toast.LENGTH_SHORT).show()
                loadJobs()
            }.onFailure {
                Toast.makeText(this@JobsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showCreateJobDialog() {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 24, 44, 8)
        }
        val types = arrayOf("vacancy", "freelance")
        val typeLbls = arrayOf("🏢 Vakansiya (Doimiy ish)", "⚡ Frilans buyurtma")
        val spType = Spinner(this).apply {
            adapter = ArrayAdapter(this@JobsActivity, android.R.layout.simple_spinner_dropdown_item, typeLbls)
        }
        val etTitle = EditText(this).apply { hint = "Lavozim yoki buyurtma nomi" }
        val etCompany = EditText(this).apply { hint = "Kompaniya / Jamoa nomi" }
        val etDesc = EditText(this).apply { hint = "Talablar va vazifalar (kamida 6 belgi)" }
        val etBudget = EditText(this).apply { hint = "Maosh yoki byudjet (masalan: 800 USD)" }
        val etLoc = EditText(this).apply { hint = "Shahar (masalan: Toshkent)" }
        val swRemote = SwitchMaterial(this).apply {
            text = "Masofaviy (Remote) mumkin"
            isChecked = true
        }
        listOf(spType, etTitle, etCompany, etDesc, etBudget, etLoc, swRemote).forEach { box.addView(it) }
        val scroll = android.widget.ScrollView(this).apply { addView(box) }

        AlertDialog.Builder(this)
            .setTitle("💼 Yangi ish / buyurtma e'loni")
            .setView(scroll)
            .setPositiveButton("Joylashtirish") { _, _ ->
                val title = etTitle.text.toString().trim()
                val desc = etDesc.text.toString().trim()
                if (title.length < 3 || desc.length < 6) {
                    Toast.makeText(this, "Sarlavha va tavsifni to'liq yozing", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                val req = JobActionRequest(
                    subAction = "create",
                    listingType = types.getOrElse(spType.selectedItemPosition) { "vacancy" },
                    title = title,
                    companyName = etCompany.text.toString().trim(),
                    description = desc,
                    budgetText = etBudget.text.toString().trim(),
                    locationText = etLoc.text.toString().trim(),
                    remoteAllowed = if (swRemote.isChecked) 1 else 0
                )
                val api = RetrofitClient.getApiService(tokenManager)
                lifecycleScope.launch {
                    runCatching {
                        val res = api.jobAction(req)
                        Toast.makeText(this@JobsActivity, res.message ?: "E'lon joylandi!", Toast.LENGTH_SHORT).show()
                        loadJobs()
                    }.onFailure {
                        Toast.makeText(this@JobsActivity, RetrofitClient.parseError(it), Toast.LENGTH_LONG).show()
                    }
                }
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private inner class JobsAdapter(
        private val onClick: (JobListingDto) -> Unit
    ) : RecyclerView.Adapter<JobsAdapter.Holder>() {

        private var list = emptyList<JobListingDto>()

        fun submit(items: List<JobListingDto>) {
            list = items
            notifyDataSetChanged()
        }

        inner class Holder(val b: ItemFeatureCardBinding) : RecyclerView.ViewHolder(b.root)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder =
            Holder(ItemFeatureCardBinding.inflate(LayoutInflater.from(parent.context), parent, false))

        override fun getItemCount(): Int = list.size

        override fun onBindViewHolder(holder: Holder, position: Int) {
            val j = list[position]
            val b = holder.b
            b.ivFeatureImage.visibility = View.GONE
            b.tvFeatureBadge.text = if (j.listingType == "freelance") "⚡ Frilans" else "🏢 Vakansiya"
            val loc = if (j.remoteAllowed) "${j.locationText.ifBlank { "Global" }} • Remote" else j.locationText
            b.tvFeatureMetaTop.text = "${j.companyName.ifBlank { "@${j.authorUsername}" }} • $loc"
            b.tvFeatureTitle.text = j.title
            b.tvFeatureSubtitle.text = j.description
            val appState = when {
                j.isMine -> " • 📥 ${j.applicationsCount} ariza"
                j.hasApplied -> " • ✅ Topshirilgan (${j.myAppStatus ?: "pending"})"
                else -> ""
            }
            b.tvFeatureMeta.text = "${j.budgetText.ifBlank { "Kelishilgan" }}$appState"

            b.btnFeatureSecondary.visibility = View.GONE
            b.btnFeaturePrimary.visibility = View.VISIBLE
            b.btnFeaturePrimary.text = when {
                j.isMine -> "Arizalar (${j.applicationsCount})"
                j.hasApplied -> "✅ Yuborilgan"
                else -> "📨 Ariza berish"
            }
            b.btnFeaturePrimary.setOnClickListener { onClick(j) }
            b.root.setOnClickListener { onClick(j) }
        }
    }
}
